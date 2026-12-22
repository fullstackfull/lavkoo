<?php

namespace App\Services\Payments\Bnpl;

use App\Enums\Bnpl\Operation;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Services\RefundStatusService;
use App\Services\Storefront\RefundPayout;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * What happens to a buy-now-pay-later promise because of the order it pays for (D2-09, third criterion).
 *
 * An order names its promise with the two columns every digitally paid order carries: the gateway it was paid through and the reference it was
 * paid under. {@see open()} is the one place that reads them, and with the mode off, or for an order paid any other way, it answers null
 * without reading anything.
 *
 * Two kinds of caller come here. **A person at the order page decides an amount**: how much is taken now, how much goes back. Each decision has
 * a key of its own, made with the form, so a second click is the same decision and a second decision for the same amount is another. **An event
 * of the order leaves nothing to decide**: the last order of a promise is cancelled before anything was taken, or the refund desk refunds one.
 * Those keys are made of the event, so an event that is heard twice moves money once.
 *
 * What is asked, what it holds while it has no answer and what is refused is {@see BnplSettlement}'s.
 */
final class BnplOrderDesk
{
    /** The key a promise is given up under because its orders were cancelled: the same whichever path brings the news. */
    private const ORDERS_CANCELLED = 'orders-cancelled';

    private const AT_THE_ORDER_PAGE = 'order-page-';

    /** Who asked, on the operation's own row, where nobody but the order did. */
    private const THE_ORDER_ITSELF = 'system';

    public function __construct(
        private readonly BnplMode $mode,
        private readonly BnplAdapters $adapters,
        private readonly BnplSettlement $settlement,
        private readonly RefundPayout $payout,
    ) {
    }

    /** The order with the promise that pays for it, or null for an order that was not paid later. */
    public function open(?Order $order): ?BnplPaidOrder
    {
        if ($order === null || !$this->mode->concerns((string) $order->payment_method)) {
            return null;
        }

        $promise = BnplPaymentAttempt::query()
            ->where('provider', strtolower((string) $order->payment_method))
            ->where('provider_reference', (string) $order->transaction_ref)
            ->first();

        return $promise === null
            ? null
            : new BnplPaidOrder(order: $order, promise: $promise, orders: $this->ordersPaidBy(collect([$promise]))->first() ?? collect());
    }

    /**
     * What to propose as the next capture: this order's own share of the promise, and never more than is left of it. Null where the share cannot
     * be told, because an amount that is proposed is usually accepted.
     */
    public function amountToCapture(BnplPaidOrder $paid): ?string
    {
        $left = $paid->promise->capturableRemainder();

        if ($paid->othersOfTheSamePromise()->isEmpty()) {
            return $left;
        }

        $share = $this->shareInTheMoneyOfThePromise($paid, ['amount' => $paid->order->order_amount, 'order_id' => $paid->order->id]);

        return $share === null ? null : (string) BigDecimal::min($share, $left);
    }

    /** A person takes some or all of what is left of the promise. */
    public function capture(BnplPaidOrder $paid, string $amount, string $requestKey, int $by): BnplOperationResult
    {
        if ($paid->isCancelled()) {
            return BnplOperationResult::refused(BnplOperationResult::ORDER_CANCELLED);
        }

        return $this->ask($paid->promise, fn (BnplProvider $provider): BnplOperationResult => $this->settlement->capture(
            attempt: $paid->promise,
            provider: $provider,
            amount: $amount,
            idempotencyKey: self::AT_THE_ORDER_PAGE . $requestKey,
            requestedBy: $by,
            requestedByType: 'admin',
        ));
    }

    /** A person gives the promise of cancelled orders up: the one the provider refused to take back when they were cancelled. */
    public function giveUp(BnplPaidOrder $paid, string $requestKey, int $by): BnplOperationResult
    {
        if (!$paid->everyOrderIsCancelled()) {
            return BnplOperationResult::refused(BnplOperationResult::AN_ORDER_STANDS);
        }

        return $this->ask($paid->promise, fn (BnplProvider $provider): BnplOperationResult => $this->settlement->cancel(
            attempt: $paid->promise,
            provider: $provider,
            idempotencyKey: self::AT_THE_ORDER_PAGE . $requestKey,
            requestedBy: $by,
            requestedByType: 'admin',
        ));
    }

    /** A person sends some or all of what was taken back to the customer, through the provider. */
    public function refund(BnplPaidOrder $paid, string $amount, ?string $reason, string $requestKey, int $by): BnplOperationResult
    {
        return $this->ask($paid->promise, fn (BnplProvider $provider): BnplOperationResult => $this->settlement->refund(
            attempt: $paid->promise,
            provider: $provider,
            amount: $amount,
            idempotencyKey: self::AT_THE_ORDER_PAGE . $requestKey,
            reason: $reason,
            requestedBy: $by,
            requestedByType: 'admin',
        ));
    }

    /**
     * An order was cancelled, and is said to be once its cancellation is committed.
     *
     * Before anything was taken the promise is given up, when the last of the orders it pays for is cancelled. After a capture nothing happens
     * here: the money is the shop's then, and how much of it goes back is a person's decision about an amount.
     *
     * No path has to call this for the rule to hold, because {@see BnplReconciliation} asks {@see whoseOrdersAreAllCancelled()} on every run. A
     * path that does call it has the customer released at once.
     */
    public function orderWasCancelled(Order $order): ?BnplOperationResult
    {
        $promise = $this->open($order)?->promise;

        return $promise === null || $this->whoseOrdersAreAllCancelled(collect([$promise]))->isEmpty() || !$promise->statusEnum()->isCancellable()
            ? null
            : $this->giveUpForCancelledOrders($promise);
    }

    /** One promise whose every order is cancelled, given up under the one key such a promise is given up under. */
    public function giveUpForCancelledOrders(BnplPaymentAttempt $promise): BnplOperationResult
    {
        $result = $this->ask($promise, fn (BnplProvider $provider): BnplOperationResult => $this->settlement->cancel(
            attempt: $promise,
            provider: $provider,
            idempotencyKey: self::ORDERS_CANCELLED,
            requestedByType: self::THE_ORDER_ITSELF,
        ));

        if ($result->outcome !== null) {
            // Refused for good, and nobody is standing there to read the answer: the customer still owes instalments for nothing.
            Log::warning('bnpl.the_promise_of_a_cancelled_order_still_stands', ['attempt' => $promise->external_identifier]);
        }

        return $result;
    }

    /**
     * Those of these promises that pay for nothing any more: their orders are all there, and every one is cancelled. While a cart is still being
     * made into its orders, or stopped half way, the ones that exist do not speak for the ones that do not.
     *
     * @param Collection<int, BnplPaymentAttempt> $promises
     *
     * @return Collection<int, BnplPaymentAttempt>
     */
    public function whoseOrdersAreAllCancelled(Collection $promises): Collection
    {
        $orders = $this->ordersPaidBy($promises);

        return $promises->whereNotNull('hook_completed_at')->filter(
            static fn (BnplPaymentAttempt $promise): bool => $orders->get(self::paidWith($promise->provider, $promise->provider_reference))
                ?->every(static fn (Order $order): bool => $order->order_status === BnplPaidOrder::CANCELLED) === true,
        );
    }

    /**
     * The refund desk refunds one line of an order: its share of what was paid goes back through the provider, and not to the wallet.
     *
     * Asked before the refund is recorded and outside its transaction, and {@see BnplOperationResult::isDone()} is what says that it may be
     * recorded. Asked again after an answer was lost, it asks about the same money. After a refusal it asks anew, because the reason a provider
     * refused today may be gone tomorrow. Null for an order that was not paid later, and then the refund desk goes on as it always did.
     */
    public function refundWasDecided(Order $order, RefundRequest $refund): ?BnplOperationResult
    {
        $paid = $this->open($order);

        if ($paid === null) {
            return null;
        }

        $amount = $this->shareInTheMoneyOfThePromise($paid, $refund);

        return $amount === null
            ? BnplOperationResult::refused(BnplOperationResult::NO_SHARE_OF_THE_PAYMENT)
            : $this->ask($paid->promise, fn (BnplProvider $provider): BnplOperationResult => $this->settlement->refund(
                attempt: $paid->promise,
                provider: $provider,
                amount: $amount,
                idempotencyKey: $this->keyOfTheRefund($paid->promise, $refund),
                requestedByType: self::THE_ORDER_ITSELF,
            ));
    }

    /** The refund's own name and how often a provider has refused it so far: one question while it has no answer, and a new one after a no. */
    private function keyOfTheRefund(BnplPaymentAttempt $promise, RefundRequest $refund): string
    {
        $name = RefundStatusService::REFUND_REFERENCE_PREFIX . $refund->id . '-';
        $refused = $promise->operations()
            ->where('operation', Operation::Refund->value)
            ->where('state', BnplAttemptOperation::FAILED)
            ->where('idempotency_key', 'like', $name . '%')
            ->count();

        return $name . ($refused + 1);
    }

    /**
     * What a part of the order is worth of the money the promise was made in, or null where that cannot be told.
     *
     * @param RefundRequest|array{amount: float|int|string, order_id: int} $part
     */
    private function shareInTheMoneyOfThePromise(BnplPaidOrder $paid, RefundRequest|array $part): ?string
    {
        $share = $this->payout->shareOfTheOriginalPayment(order: $paid->order, refund: $part);

        return $share !== null && strcasecmp($share['currency'], (string) $paid->promise->authorised_currency) === 0 ? $share['amount'] : null;
    }

    /** @param Closure(BnplProvider): BnplOperationResult $question */
    private function ask(BnplPaymentAttempt $promise, Closure $question): BnplOperationResult
    {
        $provider = $this->adapters->of($promise);

        return $provider === null ? BnplOperationResult::refused(BnplEligibility::NO_ADAPTER) : $question($provider);
    }

    /**
     * The orders each of these promises pays for. Read without anybody's narrowing: what an employee or a seller is shown of the orders must not
     * decide about one they cannot see.
     *
     * @param Collection<int, BnplPaymentAttempt> $promises
     *
     * @return Collection<string, Collection<int, Order>>
     */
    private function ordersPaidBy(Collection $promises): Collection
    {
        return Order::withoutGlobalScopes()
            ->whereIn('transaction_ref', $promises->pluck('provider_reference'))
            ->orderBy('id')
            ->get(['id', 'payment_method', 'transaction_ref', 'order_status'])
            ->groupBy(static fn (Order $order): string => self::paidWith($order->payment_method, $order->transaction_ref));
    }

    private static function paidWith(?string $gateway, ?string $reference): string
    {
        return strtolower((string) $gateway) . ' ' . $reference;
    }
}
