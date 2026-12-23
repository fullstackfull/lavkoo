<?php

namespace App\Services\Refund;

use App\Models\MyFatoorahPaymentAttempt;
use App\Models\MyFatoorahRefund;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\WhatAPaymentCovered;
use App\Services\Storefront\RefundPayout;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Which order, and which refund request, a refund sent through a payment gateway belongs to (D2-15).
 *
 * The gateway refund screen knew the PAYMENT and nothing else. `MyFatoorah\RefundService::request()` has always taken `$orderId` and
 * `$refundRequestId` and the columns for them exist on `myfatoorah_refunds`, but the only caller passed neither, so every refund the
 * platform sent through a gateway was recorded against a payment attempt and against nothing a customer, an accountant or a seller could
 * find it by. A refund is the one money movement somebody always comes back to ask about, and the row could not answer "which sale".
 *
 * Both links are WORKED OUT, never guessed, and this class answers null wherever the answer is not certain:
 *
 *  - the ORDER is found through the payment the attempt belongs to: `payment_requests.transaction_id` is the reference an order of that
 *    payment carries in `orders.transaction_ref`, which is the same join the settlement guard uses to decide whether a payment already
 *    has an order ({@see \App\Services\Payments\PaymentSettlementScope::hasOrderFor()}). A payment that produced SEVERAL orders -- a
 *    multi-vendor basket becomes one order per vendor under one payment -- answers null, because a single `order_id` column cannot say
 *    "these three" and naming one of three would file the refund against an arbitrary vendor's sale;
 *  - the ORDER GROUP is what answers the multi-vendor case instead (open financial decision 7, option 7A, taken 2026-12-21). The orders
 *    of one checkout share `orders.order_group_id`, so where `order_id` must refuse, the group can still say which PURCHASE the money
 *    went back for. It is answered only when EVERY order of the payment carries the same group and that group is a real one: the column
 *    is a string defaulting to `def-order-group` (`2021_10_04_153201_add_col_to_order_table.php`), which every order written outside a
 *    multi-vendor checkout carries, and a refund filed against that placeholder would name no purchase while looking as though it named
 *    one. A single-order payment answers BOTH its order and its group, because both are then certain;
 *  - the REFUND REQUEST is found among that order's own requests, by the amount being refunded, and only when exactly one request of
 *    that order asks for exactly that amount and has been approved or paid. Two lines returned for the same amount answer null: which of
 *    them the money is for is not a thing to deduce, and recording the wrong one is worse than recording none.
 *
 * While refunds follow the payments they are of ({@see RefundPayout}, D1-10), a payment that recorded what it covered is asked for its orders
 * itself, and a request is compared by what it gives back of THIS payment: the gateway is told money of the payment, and a request is kept in
 * the amounts its order is stored in. So 37.50 riyals name the request for 10 of an order of 100 that was paid as 375.00, the one order of
 * several that it belongs to is known with it, and the refund desk does not pay the same refund again.
 *
 * It reads and writes nothing. A platform whose refund tables have not been migrated, or whose order carries no reference, is answered
 * null and the gateway refund is recorded exactly as it is recorded today.
 *
 * WHAT THIS DELIBERATELY DOES NOT DO: it does not touch the vendor or commission ledger. The ledger is moved by the refund DECISION
 * ({@see \App\Http\Controllers\Admin\Order\RefundController::settleRefund()}, which claims the decision under `RefundClaims` and reverses
 * the commission through `RefundReversalService`), and the gateway send is the money leaving afterwards. Moving it here as well would
 * reverse one refund twice, which is the defect this linkage exists to make visible rather than to create.
 */
#[Singleton]
final class GatewayRefundLink
{
    /** Statuses of a refund request whose amount is a figure somebody has agreed to pay back. */
    private const AGREED = ['approved', 'refunded'];

    /** How closely a refund request's amount must match what is being sent, in the unit the rows are kept in. */
    private const TOLERANCE = 0.005;

    /**
     * The placeholder `orders.order_group_id` carries when the order belongs to no multi-vendor checkout, which is most orders.
     *
     * It is the column's own database default, so it is not absence -- it is a value every such row really holds, which is exactly why
     * it must never be recorded as a link.
     */
    private const NO_GROUP = 'def-order-group';

    public function __construct(
        private readonly RefundPayout $payout,
        private readonly WhatAPaymentCovered $covered,
    ) {
    }

    /**
     * The order, the order group and the refund request this refund belongs to; each one null wherever it is not certain.
     *
     * @return array{order_id: ?int, order_group_id: ?string, refund_request_id: ?int}
     */
    public function of(MyFatoorahPaymentAttempt $attempt, float $amount): array
    {
        $reference = $this->referenceOf($attempt);
        $paymentId = (string) ($attempt->payment_request_id ?? '');
        $recorded = $this->payout->isEnabled()
            ? $this->covered->byThePayment(paidBy: WhatAPaymentCovered::GATEWAY, paymentId: $paymentId)->pluck('order_id')->all()
            : [];
        $orders = $this->ordersOf(reference: $reference, recorded: $recorded);

        if ($orders->count() > 1) {
            Log::info('refund.gateway_payment_has_several_orders', [
                'attempt' => $attempt->getKey(),
                'reference' => $reference,
                'orders' => $orders->pluck('id')->all(),
            ]);
        }

        $orderId = $orders->count() === 1 ? (int) $orders->first()->id : null;

        if ($recorded !== []) {
            $refund = $this->refundOutOf(paymentId: $paymentId, orderIds: $recorded, amount: $amount);

            return [
                'order_id' => $refund === null ? $orderId : (int) $refund->order_id,
                'order_group_id' => $this->theOneGroupOf($orders),
                'refund_request_id' => $refund === null ? null : (int) $refund->id,
            ];
        }

        return [
            'order_id' => $orderId,
            'order_group_id' => $this->theOneGroupOf($orders),
            'refund_request_id' => $orderId === null ? null : $this->refundRequestOf(orderId: $orderId, amount: $amount),
        ];
    }

    /**
     * Every order of this payment, with the checkout group each belongs to: ONE query, so the order and the group cannot be read from
     * two different pictures of the table.
     *
     * @param list<int|string> $recorded the orders the payment recorded that it paid for, or none, and then the ones that carry its reference
     *
     * @return Collection<int, object>
     */
    private function ordersOf(?string $reference, array $recorded): Collection
    {
        if (($reference === null && $recorded === []) || !Schema::hasTable('orders')) {
            return collect();
        }

        // `order_group_id` has been on `orders` since 2021, but this class reads nothing it has not asked for: an installation whose
        // table predates it is answered no group rather than a SQL error.
        $columns = Schema::hasColumn('orders', 'order_group_id') ? ['id', 'order_group_id'] : ['id'];

        // The query builder, not the Order model: a staff country scope on the model would hide an order that exists, and a refund
        // recorded against nothing because the operator is scoped to another market is a worse record than one recorded against nothing
        // because the payment really has no order.
        $orders = DB::table('orders');

        return ($recorded === [] ? $orders->where('transaction_ref', $reference) : $orders->whereIn('id', $recorded))->orderBy('id')->get($columns);
    }

    /**
     * The checkout group every order of this payment shares, or null when they do not share one or the one they share is the placeholder.
     *
     * The value is taken exactly as the orders carry it and never trimmed or normalised: a group recorded here is a string somebody will
     * later search the orders by, so anything but the stored bytes would be a link to a group that does not exist.
     *
     * @param Collection<int, object> $orders
     */
    private function theOneGroupOf(Collection $orders): ?string
    {
        if ($orders->isEmpty()) {
            return null;
        }

        $groups = $orders->map(static fn (object $order): string => (string) ($order->order_group_id ?? ''))->unique();

        if ($groups->count() !== 1) {
            return null;
        }

        $group = (string) $groups->first();

        return $group === '' || $group === self::NO_GROUP ? null : $group;
    }

    /** The gateway reference the orders of this payment carry, read from the payment row the attempt was made for. */
    private function referenceOf(MyFatoorahPaymentAttempt $attempt): ?string
    {
        $paymentRequestId = $attempt->payment_request_id ?? null;

        if (!is_scalar($paymentRequestId) || (string) $paymentRequestId === '' || !Schema::hasTable('payment_requests')) {
            return null;
        }

        $reference = DB::table('payment_requests')->where('id', $paymentRequestId)->value('transaction_id');

        return is_scalar($reference) && (string) $reference !== '' ? (string) $reference : null;
    }

    /**
     * The one agreed refund whose part of this payment is what is being sent, to the last of its decimals.
     *
     * One that was given back in cash or into a wallet, or that a gateway has been asked for already, is not what the money is for.
     *
     * @param list<int|string> $orderIds
     */
    private function refundOutOf(string $paymentId, array $orderIds, float $amount): ?object
    {
        $agreed = DB::table('refund_requests')->whereIn('order_id', $orderIds)->whereIn('status', self::AGREED)->orderBy('id')->get();
        $settled = DB::table('refund_transactions')
            ->whereIn('refund_id', $agreed->pluck('id'))
            ->where('payment_method', '!=', WhatAnOrderGaveBack::DIGITALLY_PAID)
            ->pluck('refund_id')
            ->concat(DB::table('myfatoorah_refunds')
                ->whereIn('refund_request_id', $agreed->pluck('id'))
                ->whereIn('status', MyFatoorahRefund::COUNTS_AGAINST_PAID)
                ->pluck('refund_request_id'));
        $orders = DB::table('orders')->whereIn('id', $agreed->pluck('order_id'))->get()->keyBy('id');

        $matching = $agreed->whereNotIn('id', $settled)->filter(function (object $refund) use ($orders, $paymentId, $amount): bool {
            $payout = $this->payout->forRefund(order: $orders->get($refund->order_id), refund: $refund);
            $part = $payout === null ? null : $this->payout->outOf(paymentId: $paymentId, payout: $payout);

            return $part !== null && Money::of($part['amount'])->equals($amount);
        });

        return $matching->count() === 1 ? $matching->first() : null;
    }

    private function refundRequestOf(int $orderId, float $amount): ?int
    {
        if ($amount <= 0 || !Schema::hasTable('refund_requests')) {
            return null;
        }

        $candidates = DB::table('refund_requests')
            ->where('order_id', $orderId)
            ->whereIn('status', self::AGREED)
            ->orderBy('id')
            ->get(['id', 'amount'])
            ->filter(static fn (object $request): bool => abs((float) $request->amount - $amount) <= self::TOLERANCE)
            ->values();

        if ($candidates->count() === 1) {
            return (int) $candidates->first()->id;
        }

        if ($candidates->count() > 1) {
            Log::info('refund.gateway_amount_matches_several_requests', ['order' => $orderId, 'amount' => $amount, 'requests' => $candidates->pluck('id')->all()]);
        }

        return null;
    }
}
