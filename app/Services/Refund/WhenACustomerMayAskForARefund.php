<?php

namespace App\Services\Refund;

use App\Models\Order;
use App\Models\OrderDetail;

/**
 * When a customer's request for the money of a line of their order comes too late or for an order that was called off, for the two doors that take it.
 * Only the pages of the order and the customer's app asked, so a request sent past them was taken.
 *
 * A shop that set no days, and a line that does not say when it arrived, are answered as before.
 */
final class WhenACustomerMayAskForARefund
{
    private const CALLED_OFF = ['canceled', 'failed', 'returned'];

    /** Why this line cannot be asked back, in the words its customer reads, or null when it can. Whether it was asked back already is the claim's to say. */
    public static function whyNot(Order $order, OrderDetail $line): ?string
    {
        return match (true) {
            in_array($order->order_status, self::CALLED_OFF, true) => translate('this_item_cannot_be_returned_here_so_ask_the_shop'),
            self::isPastItsDays($line) => translate('the_return_period_is_over'),
            default => null,
        };
    }

    /** Whole days, as the customer's app counts them: it offers the return through the last day, where the page stops at its first minute. */
    private static function isPastItsDays(OrderDetail $line): bool
    {
        $days = (int) getWebConfig(name: 'refund_day_limit');

        return $days > 0 && $line->refund_started_at !== null && (int) $line->refund_started_at->diffInDays(now()) > $days;
    }
}
