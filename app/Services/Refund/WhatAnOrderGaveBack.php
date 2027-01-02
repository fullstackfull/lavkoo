<?php

namespace App\Services\Refund;

use App\Enums\Bnpl\Operation;
use App\Enums\Payments\RefundState;
use App\Models\BnplAttemptOperation;
use App\Models\MyFatoorahRefund;
use App\Services\Money\DecimalAmount;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What has already been given back on an order, whichever way it went: the one account of it (D1-10, RF-04).
 *
 * Four things give an order's money back and each writes its own place: the refund desk a `refund_requests` row, the return of an edit the edit's
 * history row, a cancellation a credit in the wallet's ledger, and a gateway its own refund row. Whoever gives money back next has to know of all
 * four, or two of them pay the same money. {@see WhatAnOrderStillHolds} asks it for the first two, which are what a cancellation subtracts from
 * an order's amount, and {@see WhatEachPaymentStillHolds} for every one of them.
 *
 * Three are told in the unit the order is stored in and the fourth in the money of the payment it went back through. They are never added here.
 */
final class WhatAnOrderGaveBack
{
    /** The desk's word for a refund that goes back through a gateway or a bank. */
    public const DIGITALLY_PAID = 'digitally_paid';

    /** And its word for one that is credited to the customer's wallet. The third way is cash. */
    public const INTO_THE_WALLET = 'customer_wallet';

    /** The word of an edit's return that no wallet was credited with. Its screens have none for the gateway, so this is either. */
    public const BY_HAND = 'manually';

    private const REFUNDED = 'refunded';

    /**
     * What was changed on these orders and what each change left to pay or to give back.
     *
     * @param list<int|string> $orderIds
     * @return Collection<int, object>
     */
    public static function editsOf(array $orderIds): Collection
    {
        return $orderIds === [] ? collect() : DB::table('order_edit_histories')->whereIn('order_id', $orderIds)->get([
            'order_id',
            'order_due_amount', 'order_due_payment_status', 'order_due_payment_method',
            'order_return_amount', 'order_return_payment_status', 'order_return_payment_method',
        ]);
    }

    /**
     * What was given back because an edit made the order cheaper: only a return that was GIVEN is out of the order's amount.
     *
     * @param Collection<int, object> $edits
     * @param list<string>|null $by the ways it was given back to count, or null for every one of them
     */
    public static function returnsGivenBack(Collection $edits, ?array $by = null): Money
    {
        $given = $edits->where('order_return_payment_status', 'returned');

        return self::sum(($by === null ? $given : $given->whereIn('order_return_payment_method', $by))->pluck('order_return_amount'));
    }

    public static function refundedByTheDesk(int|string $orderId): Money
    {
        return self::sum(self::refundsOf($orderId)->pluck('amount'));
    }

    /** What the desk gave back beside one refund: the one whose own share is being worked out, or none when it has no row of its own yet. */
    public static function refundedByTheDeskBeside(int|string $orderId, int|string|null $refundRequestId): string|int|float
    {
        if (!Schema::hasTable('refund_requests')) {
            return 0;
        }

        return self::refundsOf($orderId)
            ->when($refundRequestId !== null, static fn (Builder $query) => $query->where('id', '!=', $refundRequestId))
            ->sum('amount');
    }

    /**
     * Each time a stored amount was given back on this order: what gave it, how much, and by which way where one was recorded.
     * A cancellation is last, because it gives back what the others left.
     *
     * @return list<array{what: GivenBack, stored: Money, by: ?string}>
     */
    public static function eachTimeOn(int|string $orderId, int|string|null $customerId): array
    {
        $returns = Schema::hasTable('order_edit_histories') ? DB::table('order_edit_histories')
            ->where('order_id', $orderId)
            ->where('order_return_payment_status', 'returned')
            ->orderBy('id')
            ->get(['id', 'order_return_amount', 'order_return_payment_method']) : collect();
        $refunds = self::refundsOf($orderId)->orderBy('id')->pluck('amount', 'id');
        $ways = $refunds->isEmpty() ? collect() : DB::table('refund_transactions')
            ->whereIn('refund_id', $refunds->keys()->all())
            ->pluck('payment_method', 'refund_id');
        $onCancellation = (new WhatACancellationGaveBack())->forOrder(['id' => $orderId, 'customer_id' => $customerId, 'is_guest' => $customerId === null]);

        return [
            ...$returns->map(static fn (object $edit): array => self::time(
                what: GivenBack::onAnEdit($edit->id),
                amount: $edit->order_return_amount,
                by: $edit->order_return_payment_method,
            )),
            ...$refunds->map(static fn (mixed $amount, int $id): array => self::time(
                what: GivenBack::byTheDesk($id),
                amount: $amount,
                by: $ways->get($id),
            ))->values(),
            ...($onCancellation === null ? [] : [self::time(what: GivenBack::onCancellation($orderId), amount: $onCancellation)]),
        ];
    }

    /**
     * Every refund the gateway of one of these payments was asked for and has not refused, in the money of that payment.
     *
     * `refund_request_id` names the desk's refund it was sent for, where that is known. `order_id` is null where the payment paid for several orders
     * and nothing says for which of them the money went back.
     *
     * @param list<string> $paymentIds ids of `payment_requests`
     *
     * @return Collection<int, object{payment_id: string, amount: string|float|int, order_id: ?int, refund_request_id: ?int}>
     */
    public static function sentThroughAGateway(array $paymentIds): Collection
    {
        return $paymentIds === [] ? collect() : self::sentByAGatewayOfItsOwn($paymentIds)->concat(self::sentOutOfAnAttempt($paymentIds));
    }

    /**
     * The part of {@see sentThroughAGateway()} that did not go through the payments engine: a person sends it on the gateway's own page of the panel.
     *
     * @param list<string> $paymentIds
     * @param bool $withPromises whether the promises to pay later are read as well
     */
    public static function sentByAGatewayOfItsOwn(array $paymentIds, bool $withPromises = true): Collection
    {
        return $paymentIds === [] ? collect() : self::sentThroughMyFatoorah($paymentIds)->concat($withPromises ? self::sentForAPromiseToPayLater($paymentIds) : []);
    }

    /** @param list<string> $paymentIds */
    private static function sentThroughMyFatoorah(array $paymentIds): Collection
    {
        if (!Schema::hasTable('myfatoorah_refunds') || !Schema::hasTable('myfatoorah_payment_attempts')) {
            return collect();
        }

        return DB::table('myfatoorah_refunds')
            ->join('myfatoorah_payment_attempts', 'myfatoorah_payment_attempts.id', '=', 'myfatoorah_refunds.payment_attempt_id')
            ->whereIn('myfatoorah_payment_attempts.payment_request_id', $paymentIds)
            ->whereIn('myfatoorah_refunds.status', MyFatoorahRefund::COUNTS_AGAINST_PAID)
            ->get([
                'myfatoorah_payment_attempts.payment_request_id as payment_id',
                'myfatoorah_refunds.amount',
                'myfatoorah_refunds.order_id',
                'myfatoorah_refunds.refund_request_id',
            ]);
    }

    /** @param list<string> $paymentIds */
    private static function sentOutOfAnAttempt(array $paymentIds): Collection
    {
        if (!Schema::hasTable('payment_attempt_refunds')) {
            return collect();
        }

        return DB::table('payment_attempt_refunds')
            ->join('payment_attempts', 'payment_attempts.id', '=', 'payment_attempt_refunds.attempt_id')
            ->whereIn('payment_attempts.payment_request_id', $paymentIds)
            ->whereNotIn('payment_attempt_refunds.state', [RefundState::REFUSED->value, RefundState::CLAIMED->value])
            ->get([
                'payment_attempts.payment_request_id as payment_id',
                'payment_attempt_refunds.amount',
                'payment_attempt_refunds.order_id',
                'payment_attempt_refunds.refund_request_id',
            ]);
    }

    /** @param list<string> $paymentIds */
    private static function sentForAPromiseToPayLater(array $paymentIds): Collection
    {
        if (!Schema::hasTable('bnpl_attempt_operations') || !Schema::hasTable('bnpl_payment_attempts')) {
            return collect();
        }

        $sent = DB::table('bnpl_attempt_operations')
            ->join('bnpl_payment_attempts', 'bnpl_payment_attempts.id', '=', 'bnpl_attempt_operations.attempt_id')
            ->whereIn('bnpl_payment_attempts.payment_request_id', $paymentIds)
            ->where('bnpl_attempt_operations.operation', Operation::Refund->value)
            ->whereIn('bnpl_attempt_operations.state', [BnplAttemptOperation::REQUESTED, BnplAttemptOperation::SUCCEEDED])
            ->get(['bnpl_payment_attempts.payment_request_id as payment_id', 'bnpl_attempt_operations.amount', 'bnpl_attempt_operations.idempotency_key']);
        $decided = $sent->map(static fn (object $refund): ?int => BnplOrderDesk::refundRequestNamedBy($refund->idempotency_key));
        $orders = $decided->filter()->isEmpty()
            ? collect()
            : DB::table('refund_requests')->whereIn('id', $decided->filter()->unique()->all())->pluck('order_id', 'id');

        return $sent->map(static fn (object $refund, int $index): object => (object) [
            'payment_id' => $refund->payment_id,
            'amount' => $refund->amount,
            'order_id' => $orders->get($decided[$index]),
            'refund_request_id' => $decided[$index],
        ]);
    }

    /** @return array{what: GivenBack, stored: Money, by: ?string} */
    private static function time(GivenBack $what, string|float|int|null $amount, ?string $by = null): array
    {
        return ['what' => $what, 'stored' => self::money($amount), 'by' => $by];
    }

    private static function refundsOf(int|string $orderId): Builder
    {
        return DB::table('refund_requests')->where('order_id', $orderId)->where('status', self::REFUNDED);
    }

    /** @param Collection<int, mixed> $amounts */
    private static function sum(Collection $amounts): Money
    {
        return Money::sum($amounts->map(static fn (mixed $amount): Money => self::money($amount)));
    }

    /** Exact, digit by digit: {@see Money::of()} takes a float to six places, and an amount here may be stored with more. */
    private static function money(string|float|int|null $amount): Money
    {
        return Money::of(DecimalAmount::canonical($amount) ?? 0);
    }
}
