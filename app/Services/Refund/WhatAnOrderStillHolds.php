<?php

namespace App\Services\Refund;

use App\Services\Customer\WalletOrderDebit;
use App\Services\Money\DecimalAmount;
use App\Services\OperationalCosts\Support\Money;
use ArrayAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What an order still holds of its customer's money, and how much of it came out of their wallet (e:331): the two figures a cancellation
 * can give back, in the amounts the order is stored in.
 *
 * No column holds either. `orders.paid_amount` is what a TILL was handed: no website or app checkout writes it, so an order paid from the
 * wallet there says 0. And `orders.order_amount` is what the order costs today, which an edit moves after the money was taken. So both are
 * worked out from what the order recorded:
 *
 *  - at its checkout an order was charged what it costs now, less the dues that were paid since, plus the returns that were given back;
 *  - the wallet is debited ONCE for a whole checkout and the debit is rounded once, so an order that shares its checkout with others carries
 *    its share of that rounding. The orders are added up in the order of their ids and each is given the difference it makes to the rounded
 *    sum, so the shares add up to the one debit, whatever was rounded away;
 *  - what a checkout adds up is each order BEFORE its referral discount, which comes off the order's amount and not off the debit: orders of
 *    90 and 45 under a discount of ten per cent were one debit of 150, and 150 is what the customer's wallet is short of;
 *  - a till debits one sale at a time and rounds nothing, so a counter sale's share is the sale.
 *
 * What the refund desk has given back comes off the whole order, whichever way the desk paid it.
 */
final readonly class WhatAnOrderStillHolds
{
    /** Two words for one thing: both checkouts write the first and the tills write the second. The reconciler reads the same two. */
    public const WALLET_METHODS = ['pay_by_wallet', 'wallet'];

    /** The column's own default, which every order holds that shares its checkout with no other. It names no group. */
    private const NO_GROUP = 'def-order-group';

    private const POS = 'POS';

    private function __construct(
        /** The customer's money still in the order, whatever it was paid with. */
        public float $inAll,
        /** The part of it that came out of their wallet. */
        public float $fromTheWallet,
    ) {
    }

    /** @param array<string, mixed>|ArrayAccess<string, mixed> $order */
    public static function of(array|ArrayAccess $order): self
    {
        $edits = self::editsOf([$order['id']]);
        $paidLater = self::duesPaid($edits);
        $givenBack = self::returnsGivenBack($edits);
        $paidByTheWallet = self::wasPaidFromTheWallet($order);
        $atTheCheckout = $paidByTheWallet
            ? self::debitedAtTheCheckout(order: $order, edits: $edits)
            : self::chargedAtTheCheckout(order: $order, edits: $edits);

        $inAll = $atTheCheckout->plus($paidLater)->minus($givenBack)->minus(self::refundedByTheDesk($order['id']));
        $fromTheWallet = ($paidByTheWallet ? $atTheCheckout : Money::zero())
            ->plus(self::duesPaid($edits, by: self::WALLET_METHODS))
            ->minus(self::returnsGivenBack($edits, by: self::WALLET_METHODS));

        return new self(inAll: self::orNothing($inAll), fromTheWallet: self::orNothing($fromTheWallet->min($inAll)));
    }

    /** @param array<string, mixed>|ArrayAccess<string, mixed> $order */
    public static function wasPaidFromTheWallet(array|ArrayAccess $order): bool
    {
        return in_array($order['payment_method'] ?? null, self::WALLET_METHODS, true);
    }

    /** @param array<string, mixed>|ArrayAccess<string, mixed> $order */
    public static function isACounterSale(array|ArrayAccess $order): bool
    {
        return ($order['order_type'] ?? null) === self::POS;
    }

    /**
     * What the wallet was debited for this order: its share of the one debit its checkout made.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     * @param Collection<int, object> $edits
     */
    private static function debitedAtTheCheckout(array|ArrayAccess $order, Collection $edits): Money
    {
        if (self::isACounterSale($order)) {
            return self::chargedAtTheCheckout(order: $order, edits: $edits);
        }

        $before = self::addedUpBefore($order);
        $withThisOne = $before->plus(self::beforeTheReferralDiscount(order: $order, edits: $edits));

        return self::asTheCheckoutRounds(order: $order, sum: $withThisOne)->minus(self::asTheCheckoutRounds(order: $order, sum: $before));
    }

    /**
     * What the orders of the same checkout with a lower id were charged, whatever has become of each of them since.
     *
     * Read past the model, whose scopes hide the orders of another shop's market or outside an employee's countries: they are hidden from the
     * person asking and were part of the debit all the same.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    private static function addedUpBefore(array|ArrayAccess $order): Money
    {
        $group = (string) ($order['order_group_id'] ?? '');

        if ($group === '' || $group === self::NO_GROUP) {
            return Money::zero();
        }

        $earlier = DB::table('orders')
            ->where('order_group_id', $group)
            ->where('id', '<', $order['id'])
            ->whereIn('payment_method', self::WALLET_METHODS)
            ->get(['id', 'order_amount', 'refer_and_earn_discount']);

        $edits = self::editsOf($earlier->pluck('id')->all())->groupBy('order_id');

        return Money::sum($earlier->map(static fn (object $one): Money => self::beforeTheReferralDiscount(
            order: (array) $one,
            edits: $edits->get($one->id, collect()),
        )));
    }

    /**
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     * @param Collection<int, object> $edits
     */
    private static function beforeTheReferralDiscount(array|ArrayAccess $order, Collection $edits): Money
    {
        return self::chargedAtTheCheckout(order: $order, edits: $edits)->plus(self::money($order['refer_and_earn_discount'] ?? null));
    }

    /**
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     * @param Collection<int, object> $edits
     */
    private static function chargedAtTheCheckout(array|ArrayAccess $order, Collection $edits): Money
    {
        return self::money($order['order_amount'] ?? null)->minus(self::duesPaid($edits))->plus(self::returnsGivenBack($edits));
    }

    /** @param array<string, mixed>|ArrayAccess<string, mixed> $order */
    private static function asTheCheckoutRounds(array|ArrayAccess $order, Money $sum): Money
    {
        return self::money(WalletOrderDebit::asTheCheckoutOf(order: $order, orderAmountInUsd: $sum->toFloat())->amountInUsd());
    }

    /**
     * @param list<int|string> $orderIds
     * @return Collection<int, object>
     */
    private static function editsOf(array $orderIds): Collection
    {
        return $orderIds === [] ? collect() : DB::table('order_edit_histories')->whereIn('order_id', $orderIds)->get([
            'order_id',
            'order_due_amount', 'order_due_payment_status', 'order_due_payment_method',
            'order_return_amount', 'order_return_payment_status', 'order_return_payment_method',
        ]);
    }

    /**
     * What was paid later because an edit made the order dearer: only a due that was PAID is in the order's amount.
     *
     * @param Collection<int, object> $edits
     * @param list<string>|null $by the payment methods to count, or null for every one of them
     */
    private static function duesPaid(Collection $edits, ?array $by = null): Money
    {
        $paid = $edits->where('order_due_payment_status', 'paid');

        return self::sum(($by === null ? $paid : $paid->whereIn('order_due_payment_method', $by))->pluck('order_due_amount'));
    }

    /**
     * What was given back because an edit made the order cheaper: only a return that was GIVEN is out of the order's amount.
     *
     * @param Collection<int, object> $edits
     * @param list<string>|null $by the ways it was given back to count, or null for every one of them
     */
    private static function returnsGivenBack(Collection $edits, ?array $by = null): Money
    {
        $given = $edits->where('order_return_payment_status', 'returned');

        return self::sum(($by === null ? $given : $given->whereIn('order_return_payment_method', $by))->pluck('order_return_amount'));
    }

    private static function refundedByTheDesk(int|string $orderId): Money
    {
        return self::sum(DB::table('refund_requests')->where('order_id', $orderId)->where('status', 'refunded')->pluck('amount'));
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

    /** A remainder below the sixth place is what two sums of the same money differ by, and nobody is owed it. */
    private static function orNothing(Money $amount): float
    {
        return $amount->round()->isPositive() ? $amount->toFloat() : 0.0;
    }
}
