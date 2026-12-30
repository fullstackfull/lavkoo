<?php

namespace App\Services\Refund;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\Marketplace\CategoryGovernanceService;

/**
 * When a customer's request for the money of a line of their order is certainly wrong, for the two doors that take it. Only the pages of the order and
 * the app asked anything, so a request sent past them was taken for an order nobody had paid, and the desk that pays it does not look.
 *
 * It is narrower than what the pages offer: a delivered order that still says unpaid, a shop that set no days, and a line that does not say when it
 * arrived, are answered as before. The days are those of the line's category where it has its own, which are the ones the page of the product promises.
 */
final class WhenACustomerMayAskForARefund
{
    private const PAID = 'paid';

    private const DELIVERED = 'delivered';

    private const CALLED_OFF = ['canceled', 'failed', 'returned'];

    /** Why this line cannot be asked back, in the words its customer reads, or null when it can. Whether it was asked back already is the claim's to say. */
    public static function whyNot(Order $order, OrderDetail $line): ?string
    {
        return match (true) {
            in_array($order->order_status, self::CALLED_OFF, true),
            app(CategoryGovernanceService::class)->takesNothingBack(categoryId: self::categoryOf($line)) => translate('this_item_cannot_be_returned_here_so_ask_the_shop'),
            $order->payment_status !== self::PAID && $order->order_status !== self::DELIVERED => translate('this_order_has_not_been_paid_so_there_is_nothing_to_refund'),
            self::isPastItsDays($line) => translate('the_return_period_is_over'),
            default => null,
        };
    }

    /** How many days after its delivery this line may be asked back, and none where nobody has set any. A page with many lines reads the days of the shop once. */
    public static function daysOf(OrderDetail $line, int|string|null $daysOfTheShop = null): int
    {
        return app(CategoryGovernanceService::class)->returnWindowDays(categoryId: self::categoryOf($line), daysOfTheShop: $daysOfTheShop);
    }

    /** Whole days, as the customer's app counts them: it offers the return through the last day, where the page stops at its first minute. */
    private static function isPastItsDays(OrderDetail $line): bool
    {
        $days = self::daysOf($line);

        return $days > 0 && $line->refund_started_at !== null && (int) $line->refund_started_at->diffInDays(now()) > $days;
    }

    /** The category the line was sold under, from its own copy of the product. */
    private static function categoryOf(OrderDetail $line): int|string|null
    {
        $copy = is_string($line->product_details) ? json_decode($line->product_details, true) : (array) $line->product_details;

        return $copy['category_id'] ?? null;
    }
}
