<?php

namespace App\Services\Payments\Iraq\QiCard;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Contracts\EndsWhatWaits;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Local\ProviderReply;
use App\Services\Payments\Local\TheSameAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use RuntimeException;

/**
 * Qi Card, on its own page. docs/payments/iraq-qi-zain.md says what each choice rests on, what could not be read and what the contract has to answer.
 *
 * Which ways the page opens is set by Qi Card for the terminal and by nothing that is sent to it, SuperQi among them. An instalment is none of them: a
 * terminal with Aqsati on it is not one for this shop.
 */
final class QiCardConnector implements EndsWhatWaits, PaymentConnector
{
    public const KEY = 'qi_card';

    public const USER = 'username';

    public const PASSWORD = 'api_password';

    public const TERMINAL = 'terminal_id';

    public const NOTICE_KEY = 'public_key';

    public const HOST = 'base_url';

    private const CURRENCY = 'IQD';

    private const PAYMENT_NOT_FOUND = '12';

    /** What its table says of a request it did not carry out. Every other code leaves open whether a payment stands. */
    private const NOTHING_WAS_MADE = ['4', '6', '9', '11', '13', '19', '21', '26', '27', '28'];

    private const NOTHING_WENT_BACK = ['9', '12', '18', '21', '22', '27', '28'];

    private const REFUND_STATES = [
        'SUCCESS' => RefundState::GIVEN_BACK,
        'FAILED' => RefundState::REFUSED,
        // No call reads a refund again, so a person looks for it at Qi Card and says what became of it. Until then its money is not free.
        'PROCESSING' => RefundState::UNKNOWN,
    ];

    public function __construct(private readonly QiCardClient $qi)
    {
    }

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'qi_card',
            standing: GatewayStanding::CONNECTED,
            capabilities: [
                PaymentCapability::START,
                PaymentCapability::READ_STATE,
                PaymentCapability::FIND_BY_OUR_REFERENCE,
                PaymentCapability::NOTIFICATION,
                PaymentCapability::CANCEL,
                PaymentCapability::REFUND,
                PaymentCapability::PARTIAL_REFUND,
                PaymentCapability::CHECK_WITHOUT_WRITING,
                PaymentCapability::SEVERAL_ACCOUNTS,
            ],
            methods: [PaymentMethodKind::HOSTED_PAGE, PaymentMethodKind::CARD],
            fields: [
                new CredentialField(name: self::USER, words: 'qi_card_user_name', isSecret: false, help: 'qi_card_gives_it_with_the_contract'),
                new CredentialField(name: self::PASSWORD, words: 'qi_card_password', help: 'qi_card_gives_it_with_the_contract'),
                new CredentialField(name: self::TERMINAL, words: 'qi_card_terminal_number', isSecret: false, help: 'qi_card_gives_it_with_the_contract'),
                new CredentialField(name: self::NOTICE_KEY, words: 'qi_card_public_key', isRequired: false, help: 'qi_card_public_key_without_it_no_notification_is_believed'),
                new CredentialField(name: self::HOST, words: 'qi_card_live_address', isSecret: false, isRequired: false, help: 'qi_card_live_address_is_written_for_a_live_account_only'),
            ],
            currencies: [self::CURRENCY => ['places' => 0, 'step' => 1]],
            documentation: 'https://developers-gate.qi.iq',
            limit: 'qi_card_limits_in_words',
            tellsOurReference: true,
        );
    }

    public function amount(string $amount, string $currency): ExactAmount
    {
        return strtoupper($currency) === self::CURRENCY
            ? ExactAmount::of(amount: $amount, currency: $currency, places: 0)
            : throw new AmountNotExact(amount: $amount, currency: $currency);
    }

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        if ($attempt->providerReference !== null) {
            return $this->read(account: $account, attempt: $attempt);
        }

        $obstacle = $this->obstacleBetween(account: $account, attempt: $attempt);

        if ($obstacle !== null) {
            return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_' . $obstacle);
        }

        try {
            $amount = $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency);
        } catch (AmountNotExact) {
            return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_amount_not_exact');
        }

        if ($amount->units < 1 || !in_array($attempt->route->units, [null, $amount->units], true)) {
            return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_amount');
        }

        $reply = $this->qi->create(account: $account, payment: array_filter([
            'requestId' => $attempt->id,
            'amount' => $amount->units,
            'currency' => $amount->currency,
            // Its documents write no name for Arabic, so the page then opens in the language Qi Card set for the terminal.
            'locale' => LanguageOfAFolder::isArabic(app()->getLocale()) ? null : 'en_US',
            'finishPaymentUrl' => $returnTo,
            'notificationUrl' => $notifyAt,
        ]));

        if (!$reply->isGood()) {
            $isRefused = $this->isRefused(reply: $reply, codes: self::NOTHING_WAS_MADE);

            return new ProviderAnswer(state: $isRefused ? PaymentState::FAILED : PaymentState::UNKNOWN, said: self::said(reply: $reply, call: 'create'));
        }

        $payment = new QiCardPayment(reply: $reply);
        $answer = $payment->answer(redirectTo: $payment->page());

        return match (true) {
            $answer->reference === null => new ProviderAnswer(state: PaymentState::UNKNOWN, said: 'create_not_readable'),
            $answer->state !== PaymentState::WAITING => $payment->answer(),
            !QiCardAddresses::isAPage(address: $payment->page()) => $payment->answer(instead: PaymentState::IN_REVIEW, because: 'page_is_not_theirs'),
            default => $answer,
        };
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $obstacle = $this->obstacleBetween(account: $account, attempt: $attempt) ?? ($attempt->providerReference === null ? 'no_reference' : null);

        if ($obstacle !== null) {
            return new ProviderAnswer(state: PaymentState::UNKNOWN, reference: $attempt->providerReference, said: $obstacle);
        }

        $reply = $this->qi->payment(account: $account, paymentId: $attempt->providerReference);

        return $reply->isGood()
            ? (new QiCardPayment(reply: $reply))->answer()
            : new ProviderAnswer(state: PaymentState::UNKNOWN, reference: $attempt->providerReference, said: self::said(reply: $reply, call: 'status'));
    }

    /**
     * After the answer to the creation was lost. That Qi Card holds no such payment is an answer; and the page of one that stands untouched has an address
     * that reached nobody, because Qi Card tells it once.
     */
    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $obstacle = $this->obstacleBetween(account: $account, attempt: $attempt);

        if ($obstacle !== null) {
            return new ProviderAnswer(state: PaymentState::UNKNOWN, said: $obstacle);
        }

        $reply = $this->qi->paymentOfRequest(account: $account, requestId: $attempt->id);
        $payment = new QiCardPayment(reply: $reply);

        return match (true) {
            $reply->isGood() && $attempt->state === PaymentState::UNKNOWN && $payment->hasNotBegun() => $payment->answer(instead: PaymentState::FAILED, because: 'the_address_of_its_page_was_lost'),
            $reply->isGood() => $payment->answer(),
            $attempt->state === PaymentState::UNKNOWN && $this->isRefused(reply: $reply, codes: [self::PAYMENT_NOT_FOUND]) => new ProviderAnswer(state: PaymentState::FAILED, said: 'it_was_never_made'),
            default => new ProviderAnswer(state: PaymentState::UNKNOWN, said: self::said(reply: $reply, call: 'status')),
        };
    }

    /** Only a payment nobody began is ended. One that was paid while it was being ended is read as paid, and its money goes back by a refund alone. */
    public function end(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $obstacle = $this->obstacleBetween(account: $account, attempt: $attempt) ?? ($attempt->providerReference === null ? 'no_reference' : null);
        if ($obstacle !== null) {
            throw new RuntimeException($obstacle);
        }

        $before = $this->paymentOrThrow(account: $account, attempt: $attempt);
        if (!$before->hasNotBegun()) {
            return $before->answer();
        }

        $this->qi->cancel(account: $account, paymentId: $attempt->providerReference, requestId: self::idOf(key: 'qi-card-cancel:' . $attempt->id));

        return $this->paymentOrThrow(account: $account, attempt: $attempt)->answer();
    }

    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        $obstacle = $this->obstacleBetween(account: $account, attempt: $attempt)
            ?? ($attempt->providerReference === null ? 'no_reference' : null)
            ?? ($amount->units < 1 || $amount->currency !== self::CURRENCY ? 'amount' : null);

        if ($obstacle !== null) {
            return new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent_' . $obstacle);
        }

        $reply = $this->qi->refund(account: $account, paymentId: $attempt->providerReference, requestId: self::idOf(key: $idempotencyKey), dinars: $amount->units);

        if (!$reply->isGood()) {
            $isRefused = $this->isRefused(reply: $reply, codes: self::NOTHING_WENT_BACK);

            return new RefundAnswer(state: $isRefused ? RefundState::REFUSED : RefundState::UNKNOWN, said: self::said(reply: $reply, call: 'refund'));
        }

        $status = strtoupper($reply->text('status'));
        $agrees = $reply->text('paymentId') === $attempt->providerReference
            && $reply->whole('amount') === $amount->units
            && $reply->text('currency') === self::CURRENCY
            && $reply->flag('canceled') !== true
            && $reply->flag('successful') !== ($status !== 'SUCCESS');

        return new RefundAnswer(
            state: $agrees ? self::REFUND_STATES[$status] ?? RefundState::UNKNOWN : RefundState::UNKNOWN,
            reference: $reply->text('refundId') ?: null,
            said: $agrees ? 'refund_' . strtolower($status) : 'refund_says_something_else',
        );
    }

    /** No call for it is documented, and it is not declared, so the engine does not ask. */
    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        return new RefundAnswer(state: RefundState::UNKNOWN, reference: $refundReference, said: 'cannot_be_asked');
    }

    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        $key = (string) $account->secret(self::NOTICE_KEY);
        $payment = json_decode($notification->getContent(), true);
        $terminal = $notification->headers->get('X-Terminal-Id');

        return $key !== '' && is_array($payment)
            && in_array($terminal, [null, '', $account->secret(self::TERMINAL)], true)
            && QiCardSignature::isOf(payment: $payment, signature: (string) $notification->headers->get('X-Signature'), publicKey: $key);
    }

    /** Our own number is not among the signed fields. It only says where to look, and an attempt is looked for among those of this account. */
    public function noticeOf(Request $notification): ?Notice
    {
        $payment = json_decode($notification->getContent(), true);
        $told = ProviderReply::holding(is_array($payment) ? $payment : []);
        $request = $told->text('requestId');

        return $told->text('paymentId') === '' ? null : new Notice(
            event: 'payment_' . strtolower($told->text('status') ?: 'without_a_status') . ($told->flag('canceled') === true ? '_canceled' : ''),
            eventId: null,
            providerReference: $told->text('paymentId'),
            ourReference: Str::isUuid($request) ? strtolower($request) : null,
        );
    }

    /** Asks about a payment that was never made. Qi Card says so only to a terminal it knows, by its own user name and password. */
    public function check(AccountInUse $account): ConnectionCheck
    {
        $gap = $this->gapIn(account: $account);

        if ($gap !== null) {
            return new ConnectionCheck(asked: false, passed: false, words: 'qi_card_check_' . $gap);
        }

        $reply = $this->qi->paymentOfRequest(account: $account, requestId: (string) Str::uuid());
        $code = $reply->text('error.code');

        return match (true) {
            $code === self::PAYMENT_NOT_FOUND => new ConnectionCheck(asked: true, passed: true, words: 'qi_card_check_answered', externalMerchant: $account->secret(self::TERMINAL)),
            in_array($reply->status, [401, 403], true) || in_array($code, ['9', '27'], true) => new ConnectionCheck(asked: true, passed: false, words: 'qi_card_check_refused'),
            default => new ConnectionCheck(asked: true, passed: false, words: 'qi_card_check_no_clear_answer'),
        };
    }

    private function paymentOrThrow(AccountInUse $account, Attempt $attempt): QiCardPayment
    {
        $reply = $this->qi->payment(account: $account, paymentId: $attempt->providerReference);

        return $reply->isGood() ? new QiCardPayment(reply: $reply) : throw new RuntimeException(self::said(reply: $reply, call: 'status'));
    }

    private function obstacleBetween(AccountInUse $account, Attempt $attempt): ?string
    {
        return TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? $this->gapIn(account: $account);
    }

    private function gapIn(AccountInUse $account): ?string
    {
        $isMissing = static fn (string $name): bool => trim((string) $account->secret($name)) === '';

        return match (true) {
            $isMissing(self::USER) || $isMissing(self::PASSWORD) || $isMissing(self::TERMINAL) => 'keys_missing',
            QiCardAddresses::api(account: $account) === null => 'live_address_missing',
            default => null,
        };
    }

    /** @param list<string> $codes */
    private function isRefused(ProviderReply $reply, array $codes): bool
    {
        return in_array($reply->status, [401, 403], true) || in_array($reply->text('error.code'), $codes, true);
    }

    private static function said(ProviderReply $reply, string $call): string
    {
        $code = preg_replace('/\D+/', '', $reply->text('error.code'));

        return $reply->said($call) . ($code === '' ? '' : '_code_' . $code);
    }

    /** Qi Card takes at most 36 characters and holds each to be one request, so the same key always gives the same one. */
    private static function idOf(string $key): string
    {
        return Str::isUuid($key) ? strtolower($key) : Uuid::uuid5(Uuid::NAMESPACE_URL, $key)->toString();
    }
}
