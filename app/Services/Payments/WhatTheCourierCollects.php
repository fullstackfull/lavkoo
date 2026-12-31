<?php

namespace App\Services\Payments;

use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;

/**
 * What whoever hands an order over takes from the customer at the door, in the money the order is stored in: the cash of an unpaid
 * cash-on-delivery order, the balance of an edited order the customer chose to pay in cash, and nothing else. An unpaid transfer is not cash.
 */
final class WhatTheCourierCollects
{
    private const CASH = 'cash_on_delivery';

    public static function amountOf(Order $order): float
    {
        if ($order->payment_method === self::CASH) {
            return $order->payment_status === 'paid' ? 0.0 : max(0.0, (float) $order->order_amount - (float) $order->paid_amount);
        }

        $isTheBalanceCash = $order->latestEditHistory?->order_due_payment_method === self::CASH
            && $order->latestEditHistory?->order_due_payment_status !== 'paid';

        return $isTheBalanceCash ? max(0.0, (float) $order->edit_due_amount) : 0.0;
    }

    /** What was taken at the door of an order that has arrived, whether or not the books call it paid by now. */
    public static function amountTaken(Order $order): float
    {
        return $order->payment_method === self::CASH
            ? max(0.0, (float) $order->order_amount - (float) $order->paid_amount)
            : max(0.0, $order->latestEditHistory?->order_due_payment_method === self::CASH ? (float) $order->latestEditHistory->order_due_amount : 0.0);
    }

    /** @param Builder<Order> $orders the orders of which cash is taken at the door */
    public static function narrow(Builder $orders): Builder
    {
        return $orders->where(static fn (Builder $either): Builder => $either
            ->where('payment_method', self::CASH)
            ->orWhereHas('latestEditHistory', static fn (Builder $edit): Builder => $edit->where('order_due_payment_method', self::CASH)->where('order_due_amount', '>', 0)));
    }

    /** Whether the money that has to come before the parcel is in: cash comes at the door, everything else is confirmed first. */
    public static function theParcelMayLeave(Order $order): bool
    {
        return $order->payment_method === self::CASH || $order->payment_status === 'paid';
    }
}
