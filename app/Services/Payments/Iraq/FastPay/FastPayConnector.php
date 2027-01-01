<?php

namespace App\Services\Payments\Iraq\FastPay;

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
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Local\TheSameAccount;
use Illuminate\Http\Request;

/**
 * FastPay in Iraq, by its published requests as they stood on 2027-01-01 (docs/payments/iraq-fastpay-fib.md says what each choice rests on and what only the
 * contract answers). Begun by the server and paid on FastPay's page, in the browser and in the app alike: its package for apps wants the store password.
 *
 * Money is what its validation says of our order. Its notification is not signed, so it says only when to ask; that none came says nothing.
 */
final class FastPayConnector implements PaymentConnector
{
    public const KEY = 'fastpay';

    public const CURRENCY = 'IQD';

    /** `bill_amount` is a whole number of dinars: 5000 beside a basket of 5000, and the package asks for an amount "in IQD". */
    public const PLACES = 0;

    private const PAID = 'Success';

    /** Not published: words that leave no doubt in themselves. Money that is told of later settles all the same. */
    private const OVER = ['declined' => PaymentState::FAILED, 'expired' => PaymentState::EXPIRED];

    /** Kept with an attempt whose customer was sent to a page, so that one nobody was sent to can be told from it. */
    private const HAS_A_PAGE = 'fastpay_has_a_page';

    public function __construct(private readonly FastPayClient $fastPay, private readonly GivesBackThroughFastPay $refunds)
    {
    }

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'fastpay',
            standing: GatewayStanding::CONNECTED,
            capabilities: [
                PaymentCapability::START,
                PaymentCapability::READ_STATE,
                PaymentCapability::FIND_BY_OUR_REFERENCE,
                PaymentCapability::NOTIFICATION,
                PaymentCapability::REFUND,
                PaymentCapability::PARTIAL_REFUND,
                PaymentCapability::READ_REFUND,
                PaymentCapability::CHECK_WITHOUT_WRITING,
                PaymentCapability::SEVERAL_ACCOUNTS,
            ],
            methods: [PaymentMethodKind::HOSTED_PAGE],
            fields: FastPayAccount::fields(),
            currencies: [self::CURRENCY => ['places' => self::PLACES, 'step' => 1]],
            referenceScope: 'merchant',
            documentation: 'https://www.fast-pay.iq/integration',
            limit: 'fastpay_limits_in_words',
            tellsOurReference: true,
        );
    }

    public function amount(string $amount, string $currency): ExactAmount
    {
        return strtoupper($currency) === self::CURRENCY
            ? ExactAmount::of(amount: $amount, currency: $currency, places: self::PLACES)
            : throw new AmountNotExact(amount: $amount, currency: $currency);
    }

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        // Pressed twice, or tried again after an answer was lost: what was made is asked about and nothing is made beside it.
        if (!in_array($attempt->state, [PaymentState::CREATED, PaymentState::SENT], true) || $attempt->providerReference !== null) {
            return $this->read(account: $account, attempt: $attempt);
        }
        $refusal = self::gapBetween(account: $account, attempt: $attempt) ?? match (true) {
            $notifyAt === '' => 'notification_address_missing',
            $attempt->route->way !== null && $attempt->route->way->kind !== PaymentMethodKind::HOSTED_PAGE => 'way_is_not_carried',
            default => null,
        };
        if ($refusal !== null) {
            return self::notSent($refusal);
        }
        try {
            $amount = $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency);
        } catch (AmountNotExact) {
            return self::notSent('amount_not_exact');
        }
        if ($amount->units < 1 || !in_array($attempt->route->units, [null, $amount->units], true)) {
            return self::notSent('amount');
        }

        $reply = new FastPayReply($this->fastPay->begin(account: $account, payment: [
            'order_id' => FastPayOrder::of(attemptId: $attempt->id),
            'bill_amount' => $amount->units,
            'currency' => $amount->currency,
            'success_url' => $returnTo,
            'cancel_url' => $returnTo,
            'callback_url' => $notifyAt,
            // One line for the whole sum: what was bought, and by whom, is not FastPay's to know.
            'cart' => json_encode([['name' => $attempt->id, 'qty' => 1, 'unit_price' => $amount->units, 'sub_total' => $amount->units]]),
        ]));
        $page = $reply->text('redirect_uri');

        return match (true) {
            $reply->isDone() && FastPayAccount::isTheirs(address: $page) => new ProviderAnswer(
                state: PaymentState::WAITING,
                redirectTo: $page,
                keep: [self::HAS_A_PAGE => true],
            ),
            $reply->isDeclined() => new ProviderAnswer(state: PaymentState::FAILED, said: $reply->said('initiation')),
            default => self::notKnown($reply->isDone() ? 'page_is_not_theirs' : $reply->said('initiation')),
        };
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $gap = self::gapBetween(account: $account, attempt: $attempt);
        if ($gap !== null) {
            return self::notKnown($gap);
        }
        $order = FastPayOrder::of(attemptId: $attempt->id);
        $reply = new FastPayReply($this->fastPay->payment(account: $account, order: $order));

        return match (true) {
            $reply->hasNothing() => self::notPaidYet(attempt: $attempt),
            !$reply->isDone() => self::notKnown($reply->said('validate')),
            $reply->text('merchant_order_id') !== $order => self::notKnown('answer_about_another_payment'),
            default => new ProviderAnswer(
                state: $reply->text('status') === self::PAID ? PaymentState::COLLECTED : self::OVER[strtolower($reply->text('status'))] ?? PaymentState::UNKNOWN,
                reference: $reply->text('status') === self::PAID ? $reply->text('gw_transaction_id') ?: null : null,
                units: $reply->dinars('received_amount'),
                currency: strtoupper($reply->text('currency')) ?: null,
                ourReference: $attempt->id,
                said: 'status_' . strtolower(mb_substr($reply->text('status'), 0, 32)),
            ),
        };
    }

    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        return $this->read(account: $account, attempt: $attempt);
    }

    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        $gap = self::gapBetween(account: $account, attempt: $attempt);

        return $gap === null
            ? $this->refunds->give(account: $account, attempt: $attempt, amount: $amount, refundId: $idempotencyKey)
            : new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent_' . $gap);
    }

    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        $gap = self::gapBetween(account: $account, attempt: $attempt);

        return $gap === null
            ? $this->refunds->read(account: $account, attempt: $attempt, refundReference: $refundReference)
            : new RefundAnswer(state: RefundState::UNKNOWN, reference: $refundReference, said: $gap);
    }

    /**
     * FastPay publishes no signature. What stands for one is the address, whose unguessable word is known to this account's panel alone, and that nothing of the
     * delivery is believed: it names an order of ours, and FastPay is then asked about that order with the store's own password.
     */
    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        return FastPayAccount::gapIn(account: $account) === null && self::orderToldBy(notification: $notification) !== '';
    }

    public function noticeOf(Request $notification): ?Notice
    {
        $ours = FastPayOrder::attemptIn(order: self::orderToldBy(notification: $notification));

        return $ours === null ? null : new Notice(event: 'payment', eventId: null, providerReference: null, ourReference: $ours);
    }

    /** Asks about an order nobody has, which makes nothing. That FastPay looked and found none is the good answer: it took the store and its password. */
    public function check(AccountInUse $account): ConnectionCheck
    {
        $gap = FastPayAccount::gapIn(account: $account);
        if ($gap !== null) {
            return new ConnectionCheck(asked: false, passed: false, words: 'fastpay_check_' . $gap);
        }
        $reply = new FastPayReply($this->fastPay->payment(account: $account, order: FastPayOrder::NOBODYS));

        return match (true) {
            $reply->hasNothing() => new ConnectionCheck(asked: true, passed: true, words: 'fastpay_check_passed_the_first_payment_proves_the_rest', externalMerchant: FastPayAccount::storeOf(account: $account)),
            $reply->isDeclined() => new ConnectionCheck(asked: true, passed: false, words: 'fastpay_check_keys_refused'),
            default => new ConnectionCheck(asked: true, passed: false, words: 'fastpay_check_no_answer'),
        };
    }

    /** No transaction is no refusal: the customer may still pay on the page. Where the address of the page was lost with the answer, nobody can. */
    private static function notPaidYet(Attempt $attempt): ProviderAnswer
    {
        return match (true) {
            ($attempt->kept[self::HAS_A_PAGE] ?? false) === true => new ProviderAnswer(state: PaymentState::WAITING, said: 'not_paid_yet'),
            $attempt->state === PaymentState::UNKNOWN => new ProviderAnswer(state: PaymentState::FAILED, said: 'page_reached_nobody'),
            default => self::notKnown('no_page_yet'),
        };
    }

    private static function gapBetween(AccountInUse $account, Attempt $attempt): ?string
    {
        return TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? FastPayAccount::gapIn(account: $account);
    }

    /** In which form the delivery comes is not published, so a form and JSON are both read. */
    private static function orderToldBy(Request $notification): string
    {
        $json = json_decode($notification->getContent(), true);
        $order = (is_array($json) ? $json : $notification->request->all())['merchant_order_id'] ?? null;

        return is_string($order) ? trim($order) : '';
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
