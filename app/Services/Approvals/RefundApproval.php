<?php

namespace App\Services\Approvals;

use App\Enums\Bnpl\Operation;
use App\Models\BnplPaymentAttempt;
use App\Models\MyFatoorahPaymentAttempt;
use App\Models\MyFatoorahRefund;
use App\Models\Order;
use App\Models\OrderEditHistory;
use App\Models\RefundRequest;
use App\Services\AuditLogger;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Payments\Doors\RefundsAtTheDesk;
use App\Services\Refund\CancellationRefund;
use App\Services\Refund\GivenBack;
use App\Services\Refund\MaySendBack;
use App\Services\Refund\MoneyGivenAnotherWay;
use App\Services\Refund\NotHandedOver;
use App\Services\Refund\RecordedAnotherWay;
use App\Services\Staff\AdminStepUp;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontMarketRows;
use ArrayAccess;
use Illuminate\Http\Request;

/**
 * Whether money the panel is about to give back to a customer waits for a second person: the one question of its five doors (G-14).
 *
 * The five are the refund desk, the refund of a gateway payment, the refund of a payment a provider promised, the amount an edited order owes
 * its customer, and the cancellation of an order that pays its wallet back. Each door asks in one line, after its own refusals and immediately before the money moves, and does
 * nothing when it is given a sentence instead of null.
 *
 * The amount is read in the money the customer is given back in, against the setting of THAT currency; two currencies are never compared
 * with one figure. What has already gone back for the same order, or for the same payment, counts, because a refund cut into pieces is still
 * the same refund. With no amount set this reads the settings and nothing else.
 */
final class RefundApproval
{
    private const REFUND_DESK = 'refund_desk';

    private const GATEWAY_REFUND = 'gateway_refund';

    private const PAY_LATER_REFUND = 'pay_later_refund';

    private const EDITED_ORDER = 'edited_order';

    private const CANCELLATION = 'order_cancellation';

    /** The one status of a refund request, spelt as the column holds it, that moves money. */
    private const MONEY_MOVES = 'refunded';

    /** The state of an edited order's return, spelt as its history holds it, once the customer has the money. */
    private const HANDED_BACK = 'returned';

    /** The one status of an order whose arrival can pay its customer back. */
    private const CANCELLED = 'canceled';

    public function __construct(
        private readonly SecondApprover $approver,
        private readonly AdminStepUp $stepUp,
        private readonly StorefrontCurrency $currency,
        private readonly StorefrontMarketRows $markets,
        private readonly AuditLogger $audit,
        private readonly CancellationRefund $cancellations,
        private readonly BnplOrderDesk $payLater,
        private readonly RefundsAtTheDesk $throughTheEngine,
    ) {
    }

    /** @param array<string, mixed>|ArrayAccess<string, mixed>|null $order */
    public function whyTheRefundDeskWaits(Request $request, object|array $refund, array|ArrayAccess|null $order): ?string
    {
        if ($request['refund_status'] !== self::MONEY_MOVES || !$this->approver->mayAskFor(action: GuardedAction::Refund)) {
            return null;
        }

        return $this->whyAnOrdersMoneyWaits(
            door: self::REFUND_DESK,
            order: $order,
            stored: (float) $refund['amount'],
            content: ['payment_method' => $request['payment_method'], 'payment_info' => $request['payment_info']],
            reason: $this->reasonIn(request: $request) ?: SecondApprover::reasonIn($request['approved_note'] ?? $refund['approved_note'] ?? null),
            subject: ['type' => RefundRequest::class, 'id' => (int) $refund['id']],
            sentByTheProvider: $this->payLater->askedBackBeside(order: $order, refund: $refund)
                ?? $this->throughTheEngine->askedBackBeside(what: GivenBack::byTheDesk(refundRequestId: $refund['id']), order: $order),
        );
    }

    /** @param array<string, mixed>|ArrayAccess<string, mixed> $order */
    public function whyTheAmountOfAnEditedOrderWaits(Request $request, array|ArrayAccess $order, string|float|int $stored): ?string
    {
        if (!$this->approver->mayAskFor(action: GuardedAction::Refund)) {
            return null;
        }

        return $this->whyAnOrdersMoneyWaits(
            door: self::EDITED_ORDER,
            order: $order,
            stored: (float) $stored,
            content: ['payment_method' => $request['order_return_payment_method']],
            reason: $this->reasonIn(request: $request) ?: SecondApprover::reasonIn($request['order_return_payment_note']),
            subject: ['type' => Order::class, 'id' => (int) $order['id']],
        );
    }

    /**
     * A cancellation that pays the customer back is a refund nobody typed a word about, because the screen posts a status and nothing else.
     * It asks why whenever the panel asks its administrators again or a second person may be needed for the currency, and the words are kept
     * on the trail beside the amount.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public function whyACancellationWaits(Request $request, array|ArrayAccess $order): ?string
    {
        if ($request['order_status'] !== self::CANCELLED || !$this->cancellingAsksWhy(order: $order)) {
            return null;
        }

        $money = $this->currency->withinOrderCurrency(
            order: $order,
            callback: fn (): array => ['amount' => $this->cancellations->worthInTheMoneyInForce($order), 'currency' => getCurrencyCode()],
        );
        $reason = $this->reasonIn(request: $request);
        $subject = ['type' => Order::class, 'id' => (int) $order['id']];

        if ($this->needsASecondPerson(amount: $money['amount'], earlier: $this->alreadyReturned(order: $order), currency: $money['currency'])) {
            $waits = $this->ask(door: self::CANCELLATION, money: $money, content: [], reason: $reason, subject: $subject, country: $this->marketOf(order: $order), order: $order);
        } else {
            $waits = $reason === '' ? translate('type_why_this_order_is_cancelled_its_money_goes_back_to_the_customer') : null;
        }

        if ($waits === null) {
            $this->audit->record(
                action: 'order.cancellation_with_a_refund_requested',
                subject: $subject,
                context: array_filter($money + ['reason' => $reason]),
                country: $this->marketOf(order: $order),
            );
        }

        return $waits;
    }

    /**
     * The money of an order that is cancelled already, which a person gives back from the list of those ({@see \App\Services\Refund\MoneyOwedAfterACancellation}).
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public function whyTheMoneyOfACancelledOrderWaits(Request $request, array|ArrayAccess $order, string $way, float $stored): ?string
    {
        if ($stored <= 0.0 || !$this->approver->mayAskFor(action: GuardedAction::Refund)) {
            return null;
        }

        return $this->whyAnOrdersMoneyWaits(
            door: self::CANCELLATION,
            order: $order,
            stored: $stored,
            content: ['way' => $way],
            reason: $this->reasonIn(request: $request) ?: SecondApprover::reasonIn($request['note']),
            subject: ['type' => Order::class, 'id' => (int) $order['id']],
        );
    }

    /**
     * Whether cancelling THIS order asks for a reason, which is also what its own screen is drawn by: the cancellation pays the customer back.
     * An order that is cancelled already pays nothing back a second time, so it is asked nothing.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public function cancellingAsksWhy(array|ArrayAccess $order): bool
    {
        return $this->aCancellationMayAskWhy()
            && $order['order_status'] !== self::CANCELLED
            && $this->cancellations->wouldPayBack($order);
    }

    /** Whether one of the orders on a list may ask for a reason when it is cancelled: the question of a page that cancels many at once. */
    public function aCancellationMayAskWhy(): bool
    {
        return $this->stepUp->isRequired() || $this->approver->mayAskFor(action: GuardedAction::Refund);
    }

    /** Whether the refund form of this payment has a reason to ask for: an amount is set for the currency it was taken in. */
    public function aGatewayRefundMayWait(MyFatoorahPaymentAttempt $attempt): bool
    {
        return $this->approver->mayAskFor(action: GuardedAction::Refund, currency: $this->currencyOf(attempt: $attempt));
    }

    /** Where records of money given another way are corrected with it, a second person is needed whatever the amount is ({@see MoneyGivenAnotherWay}). */
    public function whyAGatewayRefundWaits(Request $request, MyFatoorahPaymentAttempt $attempt, float $amount, ?int $orderId, ?MaySendBack $judged = null): ?string
    {
        $currency = $this->currencyOf(attempt: $attempt);

        if (!$this->approver->mayAskFor(action: GuardedAction::Refund, currency: $currency)) {
            return null;
        }

        $earlier = (float) MyFatoorahRefund::query()->where('payment_attempt_id', $attempt->getKey())
            ->whereIn('status', MyFatoorahRefund::COUNTS_AGAINST_PAID)->sum('amount');

        $corrects = self::whatItCorrects($judged);

        if ($corrects === [] && !$this->needsASecondPerson(amount: $amount, earlier: $earlier, currency: $currency)) {
            return null;
        }

        return $this->ask(
            door: self::GATEWAY_REFUND,
            money: ['amount' => $amount, 'currency' => $currency],
            content: ['comment' => $request['comment']] + $corrects,
            reason: $this->reasonIn(request: $request) ?: SecondApprover::reasonIn($request['comment']) ?: SecondApprover::reasonIn($judged?->said?->reason),
            subject: ['type' => MyFatoorahPaymentAttempt::class, 'id' => (int) $attempt->getKey()],
            country: $orderId === null ? null : $this->marketOf(order: Order::query()->withoutGlobalScopes()->find($orderId)),
        );
    }

    /** Whether the refund form of this promise has a reason to ask for: an amount is set for the currency it was made in. */
    public function aPayLaterRefundMayWait(BnplPaymentAttempt $promise): bool
    {
        return $this->approver->mayAskFor(action: GuardedAction::Refund, currency: self::currencyOfThePromise($promise));
    }

    /**
     * The amount as the person typed it. Asked only about one the provider would be sent ({@see BnplOrderDesk::wouldAskForTheRefund()}): a figure nobody
     * can send is refused by its own door, and one that was sent already is told so.
     */
    public function whyAPayLaterRefundWaits(Request $request, BnplPaymentAttempt $promise, string $amount, ?Order $order = null, ?MaySendBack $judged = null): ?string
    {
        $currency = self::currencyOfThePromise($promise);

        if (!$this->approver->mayAskFor(action: GuardedAction::Refund, currency: $currency)) {
            return null;
        }

        $earlier = (float) $promise->refunded_amount + (float) $promise->heldTotalOf(Operation::Refund);

        $corrects = self::whatItCorrects($judged);

        if ($corrects === [] && !$this->needsASecondPerson(amount: (float) $amount, earlier: $earlier, currency: $currency)) {
            return null;
        }

        return $this->ask(
            door: self::PAY_LATER_REFUND,
            money: ['amount' => (float) $amount, 'currency' => $currency],
            content: ['reason' => $request['reason']] + $corrects,
            reason: $this->reasonIn(request: $request) ?: SecondApprover::reasonIn($request['reason']) ?: SecondApprover::reasonIn($judged?->said?->reason),
            subject: ['type' => BnplPaymentAttempt::class, 'id' => (int) $promise->getKey()],
            country: $order === null ? StorefrontCountry::of((string) $promise->storefront_country) : $this->marketOf(order: $order),
            order: $order,
        );
    }

    /** @return array<string, string> what the second person reads and agrees to, or nothing where no record is corrected */
    private static function whatItCorrects(?MaySendBack $judged): array
    {
        return $judged === null || $judged->corrected === [] ? [] : [
            NotHandedOver::RECORDS_FIELD => implode(', ', array_map(
                static fn (RecordedAnotherWay $record): string => $record->name . ': ' . $record->way . ' ' . $record->stored->toFloat(),
                $judged->corrected,
            )),
            NotHandedOver::REASON_FIELD => $judged->said->reason,
        ];
    }

    private static function currencyOfThePromise(BnplPaymentAttempt $promise): string
    {
        return (string) ($promise->authorised_currency ?? $promise->requested_currency);
    }

    /** The currency the payment was captured in, which is the one `RefundService` sends the refund in. */
    private function currencyOf(MyFatoorahPaymentAttempt $attempt): string
    {
        return (string) ($attempt->captured_currency ?? $attempt->expected_currency);
    }

    /**
     * @param array<string, mixed>|ArrayAccess<string, mixed>|null $order
     * @param array<string, mixed> $content
     * @param array{type: string, id: int} $subject
     * @param array{amount: float, currency: string}|null $sentByTheProvider what a provider was asked to send back besides
     */
    private function whyAnOrdersMoneyWaits(
        string $door,
        array|ArrayAccess|null $order,
        float $stored,
        array $content,
        string $reason,
        array $subject,
        ?array $sentByTheProvider = null,
    ): ?string {
        $money = $this->inTheOrdersMoney(order: $order, stored: $stored);
        $earlier = $this->alreadyReturned(order: $order);

        // The desk's own refunds of an order a provider gives back are among what the provider sent, so the larger of the two counts and not their sum.
        if ($sentByTheProvider !== null && strcasecmp($sentByTheProvider['currency'], $money['currency']) === 0) {
            $earlier = max($earlier, $sentByTheProvider['amount']);
        }

        return $this->needsASecondPerson(amount: $money['amount'], earlier: $earlier, currency: $money['currency'])
            ? $this->ask(door: $door, money: $money, content: $content, reason: $reason, subject: $subject, country: $this->marketOf(order: $order), order: $order)
            : null;
    }

    /** The sum is compared as it would be printed, to the last decimal of its currency: 0.7 and 0.1 are 0.8. */
    private function needsASecondPerson(float $amount, float $earlier, string $currency): bool
    {
        $from = $this->approver->refundAmount(currency: $currency);

        return $from > 0.0 && round($amount + $earlier, $this->currency->decimalsOf(currencyCode: $currency)) >= $from;
    }

    /**
     * @param array{amount: float, currency: string} $money
     * @param array<string, mixed> $content
     * @param array{type: string, id: int} $subject
     * @param array<string, mixed>|ArrayAccess<string, mixed>|null $order
     */
    private function ask(string $door, array $money, array $content, string $reason, array $subject, ?string $country, array|ArrayAccess|null $order = null): ?string
    {
        return $this->approver->whyItWaits(
            change: new GuardedChange(
                action: GuardedAction::Refund,
                operation: $door,
                content: ['subject' => $subject, 'money' => $money] + $content,
                facts: ['shown' => array_filter(['order_id' => $order['id'] ?? null] + $content)],
                permissions: ApprovalAccess::modulesOf(route: request()->route()),
                country: $country,
                subject: $subject,
                amount: $money['amount'],
                currency: $money['currency'],
            ),
            asker: auth('admin')->user(),
            reason: $reason,
        );
    }

    /**
     * A stored amount as the panel prints it for this order, with the currency it prints it in ({@see orderMoney()}).
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed>|null $order
     * @return array{amount: float, currency: string}
     */
    private function inTheOrdersMoney(array|ArrayAccess|null $order, float $stored): array
    {
        return $this->currency->withinOrderCurrency(
            order: $order,
            callback: static fn (): array => ['amount' => (float) usdToDefaultCurrency(amount: $stored), 'currency' => getCurrencyCode()],
        );
    }

    /**
     * What the refund desk has paid back for the order, and what was handed back after it was edited.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed>|null $order
     */
    private function alreadyReturned(array|ArrayAccess|null $order): float
    {
        if ($order === null) {
            return 0.0;
        }

        $stored = (float) RefundRequest::query()->withoutGlobalScopes()->where('order_id', $order['id'])->where('status', self::MONEY_MOVES)->sum('amount')
            + (float) OrderEditHistory::query()->where('order_id', $order['id'])->where('order_return_payment_status', self::HANDED_BACK)->sum('order_return_amount');

        return $this->inTheOrdersMoney(order: $order, stored: $stored)['amount'];
    }

    /**
     * The country of the shop the order was placed in, which decides who may approve: an order that names none is the default storefront's, as its
     * screens read it.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed>|null $order
     */
    private function marketOf(array|ArrayAccess|null $order): ?string
    {
        if ($order === null) {
            return null;
        }

        $market = StorefrontCountry::of((string) ($order[OrderStorefrontSnapshot::COLUMN] ?? ''));

        return $market === '' ? $this->markets->defaultCountry() : $market;
    }

    private function reasonIn(Request $request): string
    {
        return SecondApprover::reasonIn($request[SecondApprover::REASON_FIELD]);
    }
}
