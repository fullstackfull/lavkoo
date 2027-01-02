<?php

namespace App\Services\Payments\Bnpl;

use App\Enums\Bnpl\Operation;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Services\Refund\NotHandedOver;
use App\Services\Refund\WhatAnOrderGaveBack;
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
 * of the order leaves nothing to decide**: the last order of a promise is cancelled, and nobody owes what was not taken yet; or the refund desk
 * refunds one.
 * Those keys are made of the event, so an event that is heard twice moves money once.
 *
 * What is asked, what it holds while it has no answer and what is refused is {@see BnplSettlement}'s.
 */
final class BnplOrderDesk
{
    /** The key a promise is given up under because its orders were cancelled: the same whichever path brings the news. */
    private const ORDERS_CANCELLED = 'orders-cancelled';

    private const AT_THE_ORDER_PAGE = 'order-page-';

    /** Written on the end of a promise by a person who sends its one order out for what was taken so far. */
    private const GOES_OUT_FOR_WHAT_WAS_TAKEN = 'the_order_goes_out_for_what_was_taken';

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
     * Is giving this refund's money back the platform's to do, because the order was paid later? A shop decides that a return is due and has no way
     * to the provider, so its three doors ask this before they call a refund paid. With the mode off nothing is read to answer.
     */
    public function isThePlatformsToRefund(RefundRequest $refund): bool
    {
        return $this->mode->isOn() && $this->open(Order::withoutGlobalScopes()->find($refund->order_id)) !== null;
    }

    /**
     * May the refund desk record this refund of an order paid later under the way of paying it was given?
     *
     * The provider sends the promise's part back, so that is the only way there is where all of it comes out of the promise: a credit to the wallet or a
     * note of cash would be the same money given twice. Where an edit of the order was paid by something else as well, the rest goes back the way
     * the person says, and the register counts what the provider sent out of it first.
     */
    public function mayBeRecordedAs(string $wayOfPaying, BnplPaidOrder $paid, RefundRequest $refund): bool
    {
        return $wayOfPaying === WhatAnOrderGaveBack::DIGITALLY_PAID || $this->isPartlyPaidBySomethingElse($paid, $refund);
    }

    /** Is the provider the only way this refund goes back? What the form of the desk offers follows it. */
    public function isRefundedThroughTheProvider(RefundRequest $refund): bool
    {
        $paid = $this->mode->isOn() ? $this->open($refund->order) : null;

        return $paid !== null && !$this->isPartlyPaidBySomethingElse($paid, $refund);
    }

    private function isPartlyPaidBySomethingElse(BnplPaidOrder $paid, RefundRequest $refund): bool
    {
        return collect($this->payout->shareOfTheOriginalPayment(order: $paid->order, refund: $refund)['parts'] ?? [])->contains(
            static fn (array $part): bool => $part['stored']->isPositive() && $part['payment']->paymentId !== (string) $paid->promise->payment_request_id,
        );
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

    /**
     * A person gives up what is left of a promise nobody owes any more: that of cancelled orders, or the rest of one whose orders were paid for with
     * less -- a line was taken off after the customer agreed, and what was captured covers everything that goes out.
     */
    public function giveUp(BnplPaidOrder $paid, string $requestKey, int $by): BnplOperationResult
    {
        if (!$this->whatStandsIsPaidFor($paid)) {
            return BnplOperationResult::refused(BnplOperationResult::AN_ORDER_STANDS);
        }

        return $this->ask($paid->promise, fn (BnplProvider $provider): BnplOperationResult => $this->settlement->cancel(
            attempt: $paid->promise,
            provider: $provider,
            idempotencyKey: self::AT_THE_ORDER_PAGE . $requestKey,
            reason: $paid->everyOrderIsCancelled() ? null : self::GOES_OUT_FOR_WHAT_WAS_TAKEN,
            requestedBy: $by,
            requestedByType: 'admin',
        ));
    }

    /** Would {@see giveUp()} be asked of the provider now? The order page offers what this answers yes to. */
    public function mayGiveUp(BnplPaidOrder $paid): bool
    {
        return $paid->hasSomethingToGiveUp() && $this->whatStandsIsPaidFor($paid);
    }

    /**
     * Do the orders that still go out need nothing more of this promise? Yes when none does. Otherwise only when what the shop holds of it covers
     * them all: giving the rest up would send one of them out unpaid. One order that pays alone is worth what a person took for it, and that is
     * their judgement; of several, each has to have its share, and a share that cannot be told is not one that is covered.
     */
    private function whatStandsIsPaidFor(BnplPaidOrder $paid): bool
    {
        $standing = $paid->orders->reject(static fn (Order $order): bool => $order->order_status === BnplPaidOrder::CANCELLED);

        if ($standing->isEmpty() || BigDecimal::of($paid->promise->kept())->isZero()) {
            return $paid->everyOrderIsCancelled();
        }

        return $paid->orders->count() === 1 || $this->covers($paid->promise, $standing);
    }

    /**
     * Is what the shop holds of this promise enough for these orders? For the one order a person sent out for it, it is: they said so when they gave
     * the rest up.
     *
     * @param Collection<int, Order> $orders
     */
    private function covers(BnplPaymentAttempt $promise, Collection $orders): bool
    {
        if ($this->goesOutForWhatWasTaken($promise)) {
            return true;
        }

        $needed = BigDecimal::zero();

        foreach (Order::withoutGlobalScopes()->findMany($orders->pluck('id')) as $order) {
            $share = $this->shareInTheMoneyOfThePromise(
                new BnplPaidOrder(order: $order, promise: $promise, orders: $orders),
                ['amount' => $order->order_amount, 'order_id' => $order->id],
            );

            if ($share === null) {
                return false;
            }
            $needed = $needed->plus($share);
        }

        return $needed->isLessThanOrEqualTo($promise->kept());
    }

    private function goesOutForWhatWasTaken(BnplPaymentAttempt $promise): bool
    {
        return BigDecimal::of($promise->kept())->isPositive() && $promise->operations()
            ->where('operation', Operation::Cancel->value)
            ->where('state', BnplAttemptOperation::SUCCEEDED)
            ->where('reason', self::GOES_OUT_FOR_WHAT_WAS_TAKEN)
            ->exists();
    }

    /** Does an order of this promise still go out? One that does is a decision made at the order, where it can be seen. */
    public function anOrderStandsOn(BnplPaymentAttempt $promise): bool
    {
        return $this->ordersPaidBy(collect([$promise]))
            ->get(self::paidWith($promise->provider, $promise->provider_reference), collect())
            ->contains(static fn (Order $order): bool => $order->order_status !== BnplPaidOrder::CANCELLED);
    }

    /**
     * Why an order may not go out, in words, or null when it may: the promise that paid for it is over, and what was taken of it before
     * does not cover the order. Asked of every change of an order's status, so an order that was cancelled does not come back as a paid one after its
     * promise was given up, and one whose promise the provider ended does not leave.
     */
    public function whyItMayNotGoOut(Order $order): ?string
    {
        $paid = $this->open($order);

        return $paid !== null && $paid->promise->isOver() && !$this->covers($paid->promise, $this->standingWith($paid))
            ? translate('no_money_is_promised_for_this_order_any_more')
            : null;
    }

    /** @return Collection<int, Order> the orders that go out with this promise, this one counted as if it does */
    private function standingWith(BnplPaidOrder $paid): Collection
    {
        return $paid->orders->filter(
            static fn (Order $order): bool => $order->id === $paid->order->id || !in_array($order->order_status, BnplPaidOrder::DOES_NOT_GO_OUT, true),
        );
    }

    /**
     * The orders of these ended promises that stand all the same and are not covered by what was taken before the end.
     *
     * @param Collection<int, BnplPaymentAttempt> $ended
     *
     * @return Collection<int, Order>
     */
    public function ordersNotPaidForAnyMore(Collection $ended): Collection
    {
        $orders = $this->ordersPaidBy($ended);

        return $ended->flatMap(function (BnplPaymentAttempt $promise) use ($orders): Collection {
            $standing = $orders->get(self::paidWith($promise->provider, $promise->provider_reference), collect())
                ->reject(static fn (Order $order): bool => in_array($order->order_status, BnplPaidOrder::DOES_NOT_GO_OUT, true));

            return $standing->isEmpty() || $this->covers($promise, $standing) ? collect() : $standing;
        });
    }

    /** A person sends some or all of what was taken back to the customer, through the provider. */
    public function refund(BnplPaidOrder $paid, string $amount, ?string $reason, string $requestKey, int $by, ?NotHandedOver $said = null): BnplOperationResult
    {
        return $this->ask($paid->promise, fn (BnplProvider $provider): BnplOperationResult => $this->settlement->refund(
            attempt: $paid->promise,
            provider: $provider,
            amount: $amount,
            idempotencyKey: self::AT_THE_ORDER_PAGE . $requestKey,
            reason: $reason,
            requestedBy: $by,
            requestedByType: 'admin',
            said: $said,
        ));
    }

    /**
     * An order was cancelled, and is said to be once its cancellation is committed.
     *
     * What was not taken yet is given up, when the last of the orders it pays for is cancelled: all of the promise, or the rest of it after a partial
     * capture, because nothing more will be delivered for it. What was taken does not move here: how much of that goes back is a person's decision
     * about an amount.
     *
     * No path has to say it for the rule to hold, because {@see BnplReconciliation} asks {@see whoseOrdersAreAllCancelled()} on every run. A
     * path that does has the customer released at once, and says it with {@see afterTheMove()}.
     */
    public function orderWasCancelled(Order $order): ?BnplOperationResult
    {
        $promise = $this->open($order)?->promise;

        return $promise === null || $this->whoseOrdersAreAllCancelled(collect([$promise]))->isEmpty() || !$promise->hasSomethingToGiveUp()
            ? null
            : $this->giveUpForCancelledOrders($promise);
    }

    /**
     * What each writer of an order's status says once the status is stored and its transaction is over. Only a cancellation concerns a promise, and
     * with the mode off nothing is read. Whatever goes wrong here is logged and left to the next sweep: the order is cancelled either way.
     */
    public function afterTheMove(int|string $orderId, ?string $status): void
    {
        if ($status === BnplPaidOrder::CANCELLED && $this->mode->isOn()) {
            rescue(fn (): ?BnplOperationResult => $this->orderWasCancelled(Order::withoutGlobalScopes()->findOrFail($orderId)));
        }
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
        $name = $this->nameOf($refund);
        $refused = $promise->operations()
            ->where('operation', Operation::Refund->value)
            ->where('state', BnplAttemptOperation::FAILED)
            ->where('idempotency_key', 'like', $name . '%')
            ->count();

        return $name . ($refused + 1);
    }

    private function nameOf(RefundRequest $refund): string
    {
        return RefundStatusService::REFUND_REFERENCE_PREFIX . $refund->id . '-';
    }

    /** The refund request {@see keyOfTheRefund()} made this key for, or null for an amount a person sent back at a page. */
    public static function refundRequestNamedBy(string $idempotencyKey): ?int
    {
        return preg_match('/^' . preg_quote(RefundStatusService::REFUND_REFERENCE_PREFIX, '/') . '(\d+)-\d+$/', $idempotencyKey, $named) === 1
            ? (int) $named[1]
            : null;
    }

    /**
     * Would {@see refund()} ask the provider now? A second person is asked about a refund that would be sent, and not about one that is refused, or
     * that was sent by the same form a moment ago.
     */
    public function wouldAskForTheRefund(BnplPaidOrder $paid, string $amount, string $requestKey): bool
    {
        return $this->settlement->wouldAskForTheRefund(attempt: $paid->promise, amount: $amount, idempotencyKey: self::AT_THE_ORDER_PAGE . $requestKey);
    }

    /**
     * What a provider was asked to send back of the promise that pays for this order besides this refund, or null for an order that was not paid
     * later: in the money of the promise, whichever order of the cart it was for.
     *
     * @return array{amount: float, currency: string}|null
     */
    public function askedBackBeside(?Order $order, RefundRequest $refund): ?array
    {
        $promise = $this->open($order)?->promise;

        return $promise === null ? null : [
            'amount' => (float) $promise->operations()
                ->where('operation', Operation::Refund->value)
                ->whereIn('state', [BnplAttemptOperation::REQUESTED, BnplAttemptOperation::SUCCEEDED])
                ->where('idempotency_key', 'not like', $this->nameOf($refund) . '%')
                ->sum('amount'),
            'currency' => (string) $promise->authorised_currency,
        ];
    }

    /**
     * What a part of the order is worth of the money the promise was made in, or null where that cannot be told. Where another payment paid some of
     * the order as well, it is what comes out of the promise.
     *
     * @param RefundRequest|array{amount: float|int|string, order_id: int} $part
     */
    private function shareInTheMoneyOfThePromise(BnplPaidOrder $paid, RefundRequest|array $part): ?string
    {
        $payout = $this->payout->shareOfTheOriginalPayment(order: $paid->order, refund: $part);
        $share = $payout === null ? null : $this->payout->outOf(paymentId: (string) $paid->promise->payment_request_id, payout: $payout);

        return $share !== null && strcasecmp((string) $share['currency'], (string) $paid->promise->authorised_currency) === 0 ? $share['amount'] : null;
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
