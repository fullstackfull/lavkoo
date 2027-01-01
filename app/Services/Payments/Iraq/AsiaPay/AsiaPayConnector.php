<?php

namespace App\Services\Payments\Iraq\AsiaPay;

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
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Local\ProviderReply;
use App\Services\Payments\Local\TheSameAccount;
use Illuminate\Http\Request;

/**
 * AsiaPay of asiapay.iq, by its page for integration and its sample code as they stood on 2027-01-01 (docs/payments/iraq-asia-wayl.md says what each choice
 * rests on and what only a contract answers).
 *
 * Whatever a notification or a browser says, money counts only once Query Order says PAY_SUCCESS for our order, its amount and its currency.
 */
final class AsiaPayConnector implements PaymentConnector
{
    public const KEY = 'asiapay';

    /** The one word of Query Order that is written down. Any other leaves the payment undecided. */
    private const PAID = 'PAY_SUCCESS';

    private const GIVEN_BACK = 'REFUND_SUCCESS';

    private const DONE = 'SUCCESS';

    public function __construct(private readonly AsiaPayClient $asiaPay)
    {
    }

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'pay_with_asiapay',
            standing: GatewayStanding::CONNECTED,
            capabilities: [
                PaymentCapability::START,
                PaymentCapability::READ_STATE,
                PaymentCapability::FIND_BY_OUR_REFERENCE,
                PaymentCapability::NOTIFICATION,
                PaymentCapability::REFUND,
                PaymentCapability::CHECK_WITHOUT_WRITING,
                PaymentCapability::SEVERAL_ACCOUNTS,
            ],
            methods: [PaymentMethodKind::HOSTED_PAGE],
            fields: [
                new CredentialField(name: AsiaPayAccount::MERCHANT, words: 'asiapay_merchant_code', isSecret: false),
                new CredentialField(name: AsiaPayAccount::APP, words: 'asiapay_app_id', isSecret: false),
                new CredentialField(name: AsiaPayAccount::APP_KEY, words: 'asiapay_app_key'),
                new CredentialField(name: AsiaPayAccount::APP_SECRET, words: 'asiapay_app_secret'),
                new CredentialField(name: AsiaPayAccount::SIGNING_KEY, words: 'asiapay_private_key', help: 'asiapay_private_key_signs_every_request'),
                new CredentialField(name: AsiaPayAccount::ADDRESS, words: 'asiapay_live_address', isSecret: false, isRequired: false, help: 'asiapay_gives_the_live_address_with_the_contract'),
            ],
            currencies: [AsiaPayMoney::CURRENCY => ['places' => AsiaPayMoney::PLACES, 'step' => 1]],
            documentation: 'https://www.asiapay.iq/integration',
            limit: 'asiapay_limits_in_words',
            tellsOurReference: true,
        );
    }

    public function amount(string $amount, string $currency): ExactAmount
    {
        return AsiaPayMoney::of(amount: $amount, currency: $currency);
    }

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        $gap = self::gapBetween(account: $account, attempt: $attempt) ?? self::wayNotCarried(attempt: $attempt);
        if ($gap !== null) {
            return self::notSent($gap);
        }
        try {
            $amount = $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency);
        } catch (AmountNotExact) {
            return self::notSent('amount_not_exact');
        }
        if ($amount->units < 1 || !in_array($attempt->route->units, [null, $amount->units], true)) {
            return self::notSent('amount');
        }
        $token = $this->tokenOf(account: $account);
        if ($token === null) {
            return self::notSent('no_token');
        }
        $minutes = (int) config('asiapay.page_minutes');
        $endsAt = now()->addMinutes($minutes);
        $reply = $this->asiaPay->preOrder(account: $account, token: $token, order: [
            'business_type' => 'BuyGoods',
            'merch_order_id' => AsiaPayReference::of(id: $attempt->id),
            'redirect_url' => $returnTo,
            'notify_url' => $notifyAt,
            'timeout_express' => $minutes . 'm',
            'title' => translate('payment'),
            'total_amount' => AsiaPayMoney::text(amount: $amount),
            'trade_type' => 'Checkout',
            'trans_currency' => AsiaPayMoney::CURRENCY,
        ]);

        return $this->opened(reply: $reply, account: $account, attempt: $attempt, endsAt: $endsAt->toIso8601ZuluString());
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $gap = self::gapBetween(account: $account, attempt: $attempt);
        $token = $gap === null ? $this->tokenOf(account: $account) : null;
        if ($token === null) {
            return self::notKnown($gap ?? 'no_token');
        }
        $order = AsiaPayReference::of(id: $attempt->id);
        $reply = $this->asiaPay->queryOrder(account: $account, token: $token, order: $order);
        $said = self::contentOf(reply: $reply);

        return match (true) {
            $said === null => self::notKnown(self::saidBy(reply: $reply, call: 'query')),
            $said->text('merch_order_id') !== $order => self::notKnown('answer_about_another_payment'),
            $said->text('order_status') !== self::PAID => self::notKnown('query_' . self::word($said->text('order_status'))),
            default => self::paid(said: $said, attempt: $attempt),
        };
    }

    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        return $this->read(account: $account, attempt: $attempt);
    }

    /** The call names no amount, so the whole payment goes back or nothing does. No way to ask about a refund is documented: one whose answer was lost waits for a person. */
    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        $gap = self::gapBetween(account: $account, attempt: $attempt)
            ?? ($this->isTheWhole(amount: $amount, attempt: $attempt) ? null : 'only_the_whole_goes_back');
        $token = $gap === null ? $this->tokenOf(account: $account) : null;
        if ($token === null) {
            return new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent_' . ($gap ?? 'no_token'));
        }
        $order = AsiaPayReference::of(id: $attempt->id);
        $reply = $this->asiaPay->refund(
            account: $account,
            token: $token,
            order: $order,
            number: AsiaPayReference::of(id: $idempotencyKey),
            // What a person wrote is not sent: it may name the customer.
            reason: translate('money_given_back'),
        );
        $said = self::contentOf(reply: $reply);

        return match (true) {
            self::isDeclined(reply: $reply) => new RefundAnswer(state: RefundState::REFUSED, said: self::saidBy(reply: $reply, call: 'refund')),
            $said === null || $said->text('merch_order_id') !== $order => new RefundAnswer(state: RefundState::UNKNOWN, said: self::saidBy(reply: $reply, call: 'refund')),
            default => new RefundAnswer(
                state: $said->text('refund_status') === self::GIVEN_BACK ? RefundState::GIVEN_BACK : RefundState::UNKNOWN,
                reference: $said->text('refund_order_id') ?: null,
                units: AsiaPayMoney::unitsIn(said: $said->text('refund_amount')),
                currency: $said->text('refund_currency') ?: null,
                said: 'refund_' . self::word($said->text('refund_status')),
            ),
        };
    }

    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        return new RefundAnswer(state: RefundState::UNKNOWN, reference: $refundReference, said: 'asiapay_documents_no_way_to_ask');
    }

    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        $told = self::toldBy(notification: $notification);

        return AsiaPaySignature::holds(notification: $told, key: (string) $account->secret(AsiaPayAccount::SIGNING_KEY))
            && ($told['merch_code'] ?? null) === $account->secret(AsiaPayAccount::MERCHANT)
            && ($told['appid'] ?? null) === $account->secret(AsiaPayAccount::APP);
    }

    /** Says where to look and nothing of money. An order of another system under the same merchant is nobody's here. */
    public function noticeOf(Request $notification): ?Notice
    {
        $told = ProviderReply::holding(fields: self::toldBy(notification: $notification));
        $ours = AsiaPayReference::attemptIn(order: $told->text('merch_order_id'));

        return $ours === null ? null : new Notice(
            event: self::word($told->text('trade_status')),
            eventId: hash('sha256', implode('|', array_map($told->text(...), ['merch_order_id', 'payment_order_id', 'trans_id', 'trade_status']))),
            providerReference: null,
            ourReference: $ours,
        );
    }

    /** Asks for a token, which makes nothing. That proves the app key and its secret; the rest is proved by the first payment. */
    public function check(AccountInUse $account): ConnectionCheck
    {
        $gap = AsiaPayAccount::gapIn(account: $account);
        if ($gap !== null) {
            return new ConnectionCheck(asked: false, passed: false, words: 'asiapay_check_' . $gap);
        }
        $reply = $this->asiaPay->token(account: $account);

        return match (true) {
            self::tokenIn(reply: $reply) !== null => new ConnectionCheck(asked: true, passed: true, words: 'asiapay_check_passed_the_first_payment_proves_the_rest'),
            $reply->isTurnedDown() || $reply->isGood() => new ConnectionCheck(asked: true, passed: false, words: 'asiapay_check_keys_refused'),
            default => new ConnectionCheck(asked: true, passed: false, words: 'asiapay_check_no_answer'),
        };
    }

    /**
     * The page stays open until its time is over, and no way to close it is documented. It is therefore held as something to pay with: while it may still take
     * the money no other gateway opens, and the customer is led back to the same page.
     */
    private function opened(ProviderReply $reply, AccountInUse $account, Attempt $attempt, string $endsAt): ProviderAnswer
    {
        if (self::isDeclined(reply: $reply)) {
            return new ProviderAnswer(state: PaymentState::FAILED, said: self::saidBy(reply: $reply, call: 'preorder'));
        }
        $said = self::contentOf(reply: $reply);
        $page = (string) $said?->text('redirect_url');

        return match (true) {
            $said === null => self::notKnown(self::saidBy(reply: $reply, call: 'preorder')),
            $said->text('merch_order_id') !== AsiaPayReference::of(id: $attempt->id) => self::notKnown('answer_about_another_payment'),
            !AsiaPayAccount::isItsPage(account: $account, page: $page) => self::notKnown('page_is_not_of_asiapay'),
            default => new ProviderAnswer(
                state: PaymentState::WAITING,
                ourReference: $attempt->id,
                redirectTo: $page,
                keep: array_filter(['asiapay_prepay_id' => $said->text('prepay_id')]),
                shown: new ShownToPay(as: ShownToPay::LINK, text: $page, endsAt: $endsAt),
            ),
        };
    }

    private static function paid(ProviderReply $said, Attempt $attempt): ProviderAnswer
    {
        return new ProviderAnswer(
            state: PaymentState::COLLECTED,
            reference: $said->text('payment_order_id') ?: null,
            units: AsiaPayMoney::unitsIn(said: $said->text('total_amount')),
            currency: $said->text('trans_currency') ?: null,
            externalMerchant: $said->text('merch_code') ?: null,
            ourReference: $attempt->id,
            keep: array_filter(['asiapay_trans_id' => $said->text('trans_id')]),
        );
    }

    private function isTheWhole(ExactAmount $amount, Attempt $attempt): bool
    {
        return $amount->currency === AsiaPayMoney::CURRENCY
            && $amount->units === $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency)->units;
    }

    private function tokenOf(AccountInUse $account): ?string
    {
        return self::tokenIn(reply: $this->asiaPay->token(account: $account));
    }

    /** The documentation returns it with the word `Bearer` before it. */
    private static function tokenIn(ProviderReply $reply): ?string
    {
        $token = $reply->isGood() ? $reply->text('token') : '';

        return match (true) {
            $token === '' => null,
            str_starts_with($token, 'Bearer ') => $token,
            default => 'Bearer ' . $token,
        };
    }

    /** What a good answer holds, null where it is none. */
    private static function contentOf(ProviderReply $reply): ?ProviderReply
    {
        $content = $reply->field('biz_content');

        return $reply->isGood() && $reply->text('result') === self::DONE && is_array($content) ? ProviderReply::holding(fields: $content) : null;
    }

    private static function isDeclined(ProviderReply $reply): bool
    {
        return $reply->isTurnedDown() || ($reply->isGood() && !in_array($reply->text('result'), ['', self::DONE], true));
    }

    private static function saidBy(ProviderReply $reply, string $call): string
    {
        $code = $reply->text('code');

        return $reply->said($call) . ($code === '' ? '' : '_' . self::word($code));
    }

    private static function word(string $said): string
    {
        return $said === '' ? 'nothing' : substr((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($said)), 0, 40);
    }

    /** @return array<string, mixed> */
    private static function toldBy(Request $notification): array
    {
        $told = json_decode($notification->getContent(), true);

        return is_array($told) ? $told : [];
    }

    private static function gapBetween(AccountInUse $account, Attempt $attempt): ?string
    {
        return TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? AsiaPayAccount::gapIn(account: $account);
    }

    private static function wayNotCarried(Attempt $attempt): ?string
    {
        return in_array($attempt->route->way?->kind, [null, PaymentMethodKind::HOSTED_PAGE], true) ? null : 'way_not_carried';
    }

    private static function notSent(string $why): ProviderAnswer
    {
        return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_' . $why);
    }

    private static function notKnown(string $why): ProviderAnswer
    {
        return new ProviderAnswer(state: PaymentState::UNKNOWN, said: $why);
    }
}
