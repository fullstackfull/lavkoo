<?php

namespace App\Services\Payments\Ziina;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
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
use App\Services\Payments\PaymentGatewayCatalog;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Ziina, by its documentation as it stood on 2026-12-31 (docs/payments/ziina.md says what each choice rests on and what the documentation leaves open).
 *
 * Two of those gaps shape this class. A payment cannot be looked for under our own reference, so a lost answer to `start` stays unknown until a
 * notification names it. And no answer says whether a payment was a test, so the environment is held by the attempt whose id Ziina gives back.
 */
final class ZiinaConnector implements PaymentConnector
{
    public const KEY = 'ziina';

    public const TOKEN = 'access_token';

    public const WEBHOOK_SECRET = 'webhook_secret';

    public const ACCOUNT = 'account_id';

    private const REFUND_STATES = [
        'pending' => RefundState::WAITING,
        'completed' => RefundState::GIVEN_BACK,
        'failed' => RefundState::REFUSED,
    ];

    public function __construct(private readonly ZiinaClient $ziina, private readonly PaymentGatewayCatalog $catalog)
    {
    }

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'ziina',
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
                PaymentCapability::SETTLES_IN_ANOTHER_CURRENCY,
            ],
            methods: [PaymentMethodKind::HOSTED_PAGE, PaymentMethodKind::CARD, PaymentMethodKind::APPLE_PAY, PaymentMethodKind::GOOGLE_PAY],
            fields: [
                new CredentialField(name: self::TOKEN, words: 'ziina_access_token', help: 'ziina_access_token_is_made_on_its_connect_page_and_shown_once'),
                new CredentialField(name: self::WEBHOOK_SECRET, words: 'ziina_webhook_secret', isRequired: false, help: 'ziina_webhook_secret_is_chosen_by_you_without_it_no_notification_is_believed'),
                new CredentialField(name: self::ACCOUNT, words: 'ziina_account_number', isSecret: false, isRequired: false, help: 'ziina_account_number_may_stay_empty_the_first_answer_names_it'),
            ],
            currencies: $this->currencies(),
            documentation: 'https://docs.ziina.com',
            limit: 'ziina_limits_in_words',
        );
    }

    public function amount(string $amount, string $currency): ExactAmount
    {
        $unit = $this->currencies()[strtoupper($currency)] ?? throw new AmountNotExact(amount: $amount, currency: $currency);

        return ExactAmount::of(amount: $amount, currency: $currency, places: $unit['places'], step: $unit['step']);
    }

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        if ($attempt->providerReference !== null) {
            return $this->read(account: $account, attempt: $attempt);
        }

        $token = $account->secret(self::TOKEN);

        if ($token === null || !$this->isTheAccountOf(account: $account, attempt: $attempt)) {
            return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_account');
        }

        $amount = $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency);

        if ($amount->units < max(1, (int) config('ziina.least.' . $amount->currency)) || !in_array($attempt->route->units, [null, $amount->units], true)) {
            return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_amount');
        }

        $reply = $this->ziina->createIntent(token: $token, intent: [
            'amount' => $amount->units,
            'currency_code' => $amount->currency,
            // Shown to the customer and in Ziina's own list, where a person can find a payment whose answer was lost.
            'message' => $attempt->id,
            ...ZiinaAddresses::back(returnTo: $returnTo, attemptId: $attempt->id),
            'test' => $account->isTest(),
            'allow_tips' => false,
        ]);

        if (!$reply->isGood()) {
            return new ProviderAnswer(state: $reply->isTurnedDown() ? PaymentState::FAILED : PaymentState::UNKNOWN, said: $reply->said());
        }

        $intent = new ZiinaIntent(body: $reply->body);

        return $intent->page() === null && $intent->state() === PaymentState::WAITING
            ? $intent->answer(instead: PaymentState::IN_REVIEW, because: 'page_is_not_theirs')
            : $this->judged(intent: $intent, account: $account, attempt: $attempt);
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $token = $account->secret(self::TOKEN);

        if ($token === null || $attempt->providerReference === null || !$this->isTheAccountOf(account: $account, attempt: $attempt)) {
            return new ProviderAnswer(state: PaymentState::UNKNOWN, reference: $attempt->providerReference, said: 'cannot_be_asked');
        }

        $reply = $this->ziina->intent(token: $token, id: $attempt->providerReference);

        return $reply->isGood()
            ? $this->judged(intent: new ZiinaIntent(body: $reply->body), account: $account, attempt: $attempt)
            : new ProviderAnswer(state: PaymentState::UNKNOWN, reference: $attempt->providerReference, said: $reply->said());
    }

    /** Ziina has no list and no search. Whoever holds the id reads; without it the attempt stays unknown and nothing is sent. */
    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        return $attempt->providerReference === null
            ? new ProviderAnswer(state: PaymentState::UNKNOWN, ourReference: $attempt->id, said: 'cannot_be_looked_for')
            : $this->read(account: $account, attempt: $attempt);
    }

    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        $token = $account->secret(self::TOKEN);
        $id = self::refundId(key: $idempotencyKey);

        if ($token === null || $attempt->providerReference === null || $amount->units < 1
            || $amount->currency !== strtoupper($attempt->route->currency) || !$this->isTheAccountOf(account: $account, attempt: $attempt)) {
            return new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent');
        }

        $reply = $this->ziina->createRefund(token: $token, refund: [
            'id' => $id,
            'payment_intent_id' => $attempt->providerReference,
            'amount' => $amount->units,
            'currency_code' => $amount->currency,
            'test' => $account->isTest(),
        ]);

        if ($reply->isGood()) {
            return $this->judgedRefund(reply: $reply, attempt: $attempt, id: $id, units: $amount->units);
        }

        // The id is ours, so a refusal may mean "I have this one already". What it became is read before it is called refused.
        $stands = $reply->isTurnedDown() ? $this->ziina->refund(token: $token, id: $id) : $reply;

        return match (true) {
            $stands->isGood() => $this->judgedRefund(reply: $stands, attempt: $attempt, id: $id, units: $amount->units),
            $reply->isTurnedDown() && $stands->isTurnedDown() => new RefundAnswer(state: RefundState::REFUSED, reference: $id, said: $reply->said()),
            default => new RefundAnswer(state: RefundState::UNKNOWN, reference: $id, said: $reply->said()),
        };
    }

    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        $token = $account->secret(self::TOKEN);

        if ($token === null || !$this->isTheAccountOf(account: $account, attempt: $attempt)) {
            return new RefundAnswer(state: RefundState::UNKNOWN, reference: $refundReference, said: 'cannot_be_asked');
        }

        $reply = $this->ziina->refund(token: $token, id: $refundReference);

        return $reply->isGood()
            ? $this->judgedRefund(reply: $reply, attempt: $attempt, id: $refundReference)
            : new RefundAnswer(state: RefundState::UNKNOWN, reference: $refundReference, said: $reply->said());
    }

    /** The address is the one Laravel gives behind the proxies the shop trusts (config/trustedproxy.php), so a header a stranger writes changes nothing. */
    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        $secret = $account->secret(self::WEBHOOK_SECRET);
        $signature = $notification->headers->get('X-Hmac-Signature');

        return $secret !== null && $secret !== '' && is_string($signature)
            && hash_equals(hash_hmac('sha256', $notification->getContent(), $secret), strtolower($signature))
            && IpUtils::checkIp((string) $notification->ip(), (array) config('ziina.notification_addresses'));
    }

    public function noticeOf(Request $notification): ?Notice
    {
        $sent = json_decode($notification->getContent(), true);
        $data = is_array($sent) && is_array($sent['data'] ?? null) ? $sent['data'] : [];
        $id = is_string($data['id'] ?? null) && $data['id'] !== '' ? $data['id'] : null;
        $payment = $data['payment_intent_id'] ?? null;
        $event = $id === null ? null : $sent['event'] ?? null;

        return match ($event) {
            'payment_intent.status.updated' => $this->noticeOfAPayment(event: $event, data: $data),
            'refund.status.updated' => new Notice(event: $event, eventId: null, providerReference: is_string($payment) ? $payment : null, refundReference: $id),
            default => null,
        };
    }

    /** Reads the account and nothing else. Ziina answers that question only to some tokens, so a refusal proves nothing against the token. */
    public function check(AccountInUse $account): ConnectionCheck
    {
        $token = (string) $account->secret(self::TOKEN);

        if ($token === '' || preg_match('/\s/', $token) === 1) {
            return new ConnectionCheck(asked: false, passed: false, words: 'ziina_access_token_is_missing_or_cut');
        }

        $reply = $this->ziina->account(token: $token);
        $merchant = $reply->text('account_id');
        $declared = $account->externalMerchant ?? $account->secret(self::ACCOUNT);

        return match (true) {
            $reply->status === null => new ConnectionCheck(asked: true, passed: false, words: 'ziina_did_not_answer'),
            $merchant === null => new ConnectionCheck(asked: false, passed: true, words: 'ziina_does_not_name_the_account_to_this_token_only_the_fields_were_looked_at'),
            $declared !== null && $declared !== '' && $declared !== $merchant => new ConnectionCheck(asked: true, passed: false, words: 'ziina_token_is_of_another_account', externalMerchant: $merchant),
            $reply->text('account_type') !== 'business' => new ConnectionCheck(asked: true, passed: false, words: 'ziina_account_is_not_a_business_account', externalMerchant: $merchant),
            $reply->text('status') !== 'active' => new ConnectionCheck(asked: true, passed: false, words: 'ziina_account_is_not_active', externalMerchant: $merchant),
            default => new ConnectionCheck(asked: true, passed: true, words: 'ziina_account_answered', externalMerchant: $merchant),
        };
    }

    /**
     * Money is `completed` and in agreement with what was asked. Anything that disagrees is looked at by a person, in whatever state it is: money the
     * engine can see the difference of is handed to it as money, because only then does it put the payment on the list a person works from.
     */
    private function judged(ZiinaIntent $intent, AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $answer = $intent->answer();
        $asked = $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency);
        $merchants = array_unique(array_filter([
            $attempt->route->externalMerchant,
            $attempt->kept['account_id'] ?? null,
            $account->externalMerchant,
            $account->secret(self::ACCOUNT),
        ]));

        $disagrees = match (true) {
            $attempt->providerReference !== null && $answer->reference !== $attempt->providerReference => 'another_payment',
            $answer->externalMerchant === null || array_diff($merchants, [$answer->externalMerchant]) !== [] => 'another_account',
            $answer->units !== $asked->units => 'another_amount',
            $answer->currency !== $asked->currency => 'another_currency',
            !in_array($answer->ourReference, [null, $attempt->id], true) => 'another_attempt',
            $intent->hasATip() => ZiinaIntent::MORE_WAS_TAKEN,
            default => null,
        };
        $isSeenByTheEngine = match ($disagrees) {
            'another_payment' => $answer->reference !== null,
            'another_account' => $answer->externalMerchant !== null && !in_array($attempt->route->externalMerchant, [null, $answer->externalMerchant], true),
            default => true,
        };

        return match (true) {
            $disagrees === null => $answer,
            $answer->state->isMoneyTaken() && $isSeenByTheEngine => $intent->moneyThatDisagrees(because: $disagrees),
            default => $intent->answer(instead: PaymentState::IN_REVIEW, because: $disagrees),
        };
    }

    private function judgedRefund(ZiinaReply $reply, Attempt $attempt, string $id, ?int $units = null): RefundAnswer
    {
        $given = new ZiinaIntent(body: $reply->body);
        $agrees = $given->id() === $id
            && $reply->text('payment_intent_id') === $attempt->providerReference
            && $given->currency() === strtoupper($attempt->route->currency)
            && $given->units() !== null
            && in_array($units, [null, $given->units()], true);

        return new RefundAnswer(
            state: $agrees ? self::REFUND_STATES[$reply->text('status') ?? ''] ?? RefundState::UNKNOWN : RefundState::UNKNOWN,
            reference: $id,
            units: $given->units(),
            currency: $given->currency(),
            said: $agrees ? $reply->text('status') : 'another_refund',
        );
    }

    /** @param array<string, mixed> $data */
    private function noticeOfAPayment(string $event, array $data): Notice
    {
        $says = (new ZiinaIntent(body: $data))->answer();

        return new Notice(event: $event, eventId: null, providerReference: $says->reference, ourReference: $says->ourReference, says: $says);
    }

    /**
     * The catalogue says which currencies, as it does for every gateway; how Ziina counts them is a fact of its own.
     *
     * @return array<string, array{places: int, step: int, least?: string}>
     */
    private function currencies(): array
    {
        $inThousandths = (array) config('ziina.in_thousandths');
        $least = (array) config('ziina.least');
        $counted = [];

        foreach (array_keys($this->catalog->declaredCurrencies()[self::KEY]) as $code) {
            $counted[$code] = in_array($code, $inThousandths, true) ? ['places' => 3, 'step' => 10] : ['places' => 2, 'step' => 1];
            if (isset($least[$code])) {
                $counted[$code]['least'] = (string) BigDecimal::ofUnscaledValue((int) $least[$code], $counted[$code]['places']);
            }
        }

        return $counted;
    }

    private function isTheAccountOf(AccountInUse $account, Attempt $attempt): bool
    {
        return $account->gateway === self::KEY
            && $attempt->route->gateway === self::KEY
            && $account->id === $attempt->route->accountId
            && $account->environment === $attempt->route->environment;
    }

    /** Ziina wants a UUID of ours. The same key gives the same one, so a request made again names the refund it made before. */
    private static function refundId(string $key): string
    {
        return Str::isUuid($key) ? strtolower($key) : Uuid::uuid5(Uuid::NAMESPACE_URL, 'ziina-refund:' . $key)->toString();
    }
}
