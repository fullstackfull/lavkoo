<?php

namespace App\Services\Payments\Iraq\ZainCash;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Payments\Engine\AmountNotExact;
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

/**
 * ZainCash, version 2, on its own page. docs/payments/iraq-qi-zain.md says what each choice rests on, what could not be read and what the contract has to
 * answer.
 *
 * Two gaps of its documents shape this class. No question by our own reference is described, so a lost answer to the creation stays unknown until a
 * notification names it or a person ends it. And no way to end an unpaid transaction is described, so none is offered: it ends by itself.
 */
final class ZainCashConnector implements PaymentConnector
{
    public const KEY = 'zaincash';

    public const CLIENT = 'client_id';

    public const SECRET = 'client_secret';

    public const NOTICE_KEY = 'api_key';

    public const HOST = 'base_url';

    private const CURRENCY = 'IQD';

    private const RIGHTS = [ZainCashClient::READ, ZainCashClient::PAY, ZainCashClient::GIVE_BACK, ZainCashClient::READ_REFUNDS];

    private const REFUND_STATES = [
        'COMPLETED' => RefundState::GIVEN_BACK,
        'PENDING' => RefundState::WAITING,
        'FAILED' => RefundState::REFUSED,
    ];

    private const WHOLE = 'FULL_REFUND';

    private const PART = 'PARTIAL_REFUND';

    public function __construct(private readonly ZainCashClient $zain)
    {
    }

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'zaincash',
            standing: GatewayStanding::CONNECTED,
            capabilities: [
                PaymentCapability::START,
                PaymentCapability::READ_STATE,
                PaymentCapability::NOTIFICATION,
                PaymentCapability::REFUND,
                PaymentCapability::PARTIAL_REFUND,
                PaymentCapability::READ_REFUND,
                PaymentCapability::CHECK_WITHOUT_WRITING,
                PaymentCapability::SEVERAL_ACCOUNTS,
            ],
            methods: [PaymentMethodKind::HOSTED_PAGE, PaymentMethodKind::MOBILE_WALLET],
            fields: [
                new CredentialField(name: self::CLIENT, words: 'zaincash_client_number', isSecret: false, help: 'zaincash_gives_it_with_the_contract'),
                new CredentialField(name: self::SECRET, words: 'zaincash_client_secret', help: 'zaincash_gives_it_with_the_contract'),
                new CredentialField(name: self::NOTICE_KEY, words: 'zaincash_api_key', isRequired: false, help: 'zaincash_api_key_without_it_no_notification_is_believed'),
                new CredentialField(name: self::HOST, words: 'zaincash_live_address', isSecret: false, isRequired: false, help: 'zaincash_live_address_is_written_for_a_live_account_only'),
            ],
            currencies: [self::CURRENCY => ['places' => 0, 'step' => 1]],
            documentation: 'https://docs.zaincash.iq',
            limit: 'zaincash_limits_in_words',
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

        $reply = $this->zain->begin(account: $account, transaction: [
            'language' => $this->language(),
            'externalReferenceId' => $attempt->id,
            'orderId' => $attempt->id,
            'serviceType' => (string) config('zaincash.service'),
            'amount' => ['value' => (string) $amount->units, 'currency' => $amount->currency],
            'redirectUrls' => ['successUrl' => $returnTo, 'failureUrl' => $returnTo],
        ]);

        if ($reply?->isGood() !== true) {
            return new ProviderAnswer(
                state: $reply === null || $reply->isTurnedDown() ? PaymentState::FAILED : PaymentState::UNKNOWN,
                said: $reply?->said('init') ?? 'not_sent_without_a_token',
            );
        }

        $transaction = new ZainCashTransaction(reply: $reply);
        $answer = $transaction->answer(redirectTo: $transaction->page());

        return match (true) {
            $answer->reference === null && $answer->state !== PaymentState::FAILED => new ProviderAnswer(state: PaymentState::UNKNOWN, said: 'init_not_readable'),
            $answer->state !== PaymentState::WAITING => $transaction->answer(),
            !ZainCashAddresses::isAPage(address: $transaction->page()) => $transaction->answer(instead: PaymentState::IN_REVIEW, because: 'page_is_not_theirs'),
            default => $answer,
        };
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $obstacle = $this->obstacleBetween(account: $account, attempt: $attempt) ?? ($attempt->providerReference === null ? 'cannot_be_looked_for' : null);

        if ($obstacle !== null) {
            return new ProviderAnswer(state: PaymentState::UNKNOWN, reference: $attempt->providerReference, said: $obstacle);
        }

        $reply = $this->zain->transaction(account: $account, id: $attempt->providerReference);

        return $reply?->isGood() === true
            ? (new ZainCashTransaction(reply: $reply))->answer()
            : new ProviderAnswer(state: PaymentState::UNKNOWN, reference: $attempt->providerReference, said: $reply?->said('inquiry') ?? 'not_asked_without_a_token');
    }

    /** Not declared, because no question by our own reference is described. */
    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        return $this->read(account: $account, attempt: $attempt);
    }

    /** ZainCash has one call for the whole and one for a part, and takes the first only where nothing went back before. */
    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        $obstacle = $this->obstacleBetween(account: $account, attempt: $attempt)
            ?? ($attempt->providerReference === null ? 'no_reference' : null)
            ?? ($amount->units < 1 || $amount->currency !== self::CURRENCY ? 'amount' : null);

        if ($obstacle !== null) {
            return new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent_' . $obstacle);
        }

        $isWhole = $amount->units === $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency)->units;
        $reply = $isWhole
            ? $this->zain->giveBackAll(account: $account, id: $attempt->providerReference)
            : $this->zain->giveBackPart(account: $account, id: $attempt->providerReference, dinars: $amount->units);

        return match (true) {
            $reply === null => new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent_without_a_token'),
            $reply->isGood() => $this->judgedRefund(reply: $reply, kind: $isWhole ? self::WHOLE : self::PART, units: $amount->units),
            default => new RefundAnswer(state: $reply->isTurnedDown() ? RefundState::REFUSED : RefundState::UNKNOWN, said: $reply->said('reverse')),
        };
    }

    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        $obstacle = $this->obstacleBetween(account: $account, attempt: $attempt);
        $reply = $obstacle === null ? $this->zain->refundOf(account: $account, reference: $refundReference) : null;

        return $reply === null
            ? new RefundAnswer(state: RefundState::UNKNOWN, reference: $refundReference, said: $obstacle ?? 'not_on_the_list_of_refunds')
            : $this->judgedRefund(reply: $reply);
    }

    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        return ZainCashToken::isSignedBy(token: $this->tokenIn(notification: $notification), key: (string) $account->secret(self::NOTICE_KEY));
    }

    public function noticeOf(Request $notification): ?Notice
    {
        $told = ProviderReply::holding(ZainCashToken::claims(token: $this->tokenIn(notification: $notification)));
        $ours = $told->text('data.merchantReferenceId');

        return $told->text('data.transactionId') === '' ? null : new Notice(
            event: strtolower(($told->text('eventType') ?: 'no_event') . '_' . ($told->text('data.currentStatus') ?: 'without_a_status')),
            eventId: $told->text('eventId') ?: null,
            providerReference: $told->text('data.transactionId'),
            ourReference: Str::isUuid($ours) ? strtolower($ours) : null,
        );
    }

    /** Asks for an access token with every right the shop needs, and for nothing else. */
    public function check(AccountInUse $account): ConnectionCheck
    {
        $gap = $this->gapIn(account: $account);

        if ($gap !== null) {
            return new ConnectionCheck(asked: false, passed: false, words: 'zaincash_check_' . $gap);
        }

        $reply = $this->zain->token(account: $account, rights: self::RIGHTS);
        $given = $reply->text('scope');
        $isShort = $reply->text('error') === 'invalid_scope' || ($given !== '' && array_diff(self::RIGHTS, explode(' ', $given)) !== []);

        return match (true) {
            $isShort => new ConnectionCheck(asked: true, passed: false, words: 'zaincash_check_rights_missing'),
            $reply->text('access_token') !== '' => new ConnectionCheck(asked: true, passed: true, words: 'zaincash_check_answered'),
            $reply->isTurnedDown() => new ConnectionCheck(asked: true, passed: false, words: 'zaincash_check_refused'),
            default => new ConnectionCheck(asked: true, passed: false, words: 'zaincash_check_no_clear_answer'),
        };
    }

    /** One that waits without a number could never be read again nor closed by a person, so it is called unknown. */
    private function judgedRefund(ProviderReply $reply, ?string $kind = null, ?int $units = null): RefundAnswer
    {
        $reference = $reply->text('reversalReferenceId') ?: null;
        $told = $reply->whole('amount') ?? $reply->whole('amount.value');
        $state = self::REFUND_STATES[strtoupper($reply->text('status'))] ?? RefundState::UNKNOWN;
        $agrees = ($reply->field('amount') === null || $told !== null)
            && ($units === null || in_array($told, [null, $units], true))
            && ($kind === null || in_array($reply->text('refundType'), ['', $kind], true));

        return new RefundAnswer(
            state: !$agrees || ($state === RefundState::WAITING && $reference === null) ? RefundState::UNKNOWN : $state,
            reference: $reference,
            units: $agrees ? $told : null,
            said: $agrees ? 'reverse_' . strtolower($reply->text('status') ?: 'without_a_status') : 'reverse_says_something_else',
        );
    }

    private function tokenIn(Request $notification): string
    {
        $sent = json_decode($notification->getContent(), true);
        $token = is_array($sent) ? $sent['webhook_token'] ?? null : null;

        return is_string($token) ? $token : '';
    }

    private function obstacleBetween(AccountInUse $account, Attempt $attempt): ?string
    {
        return TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? $this->gapIn(account: $account);
    }

    private function gapIn(AccountInUse $account): ?string
    {
        $isMissing = static fn (string $name): bool => trim((string) $account->secret($name)) === '';

        return match (true) {
            $isMissing(self::CLIENT) || $isMissing(self::SECRET) => 'keys_missing',
            ZainCashAddresses::api(account: $account) === null => 'live_address_missing',
            default => null,
        };
    }

    /** Its page speaks Arabic, Kurdish and English. */
    private function language(): string
    {
        $language = LanguageOfAFolder::of(app()->getLocale());

        return in_array($language, ['ar', 'ku'], true) ? $language : 'en';
    }
}
