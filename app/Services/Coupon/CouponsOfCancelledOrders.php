<?php

namespace App\Services\Coupon;

use App\Services\Platform\Policy;
use Closure;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Whether the use of a coupon comes back when the order it was used on is cancelled, asked by every count of a coupon's uses.
 *
 * Nothing is given back by a write: a checkout whose orders are all cancelled is left out of the count, and counts again when one of them is opened again. A checkout
 * of two shops of which one was cancelled was paid with the coupon and stays counted.
 */
final class CouponsOfCancelledOrders
{
    /** The name of the switch on the page of operating rules. */
    public const RULE = 'coupon_comes_back_when_an_order_is_cancelled';

    private const CANCELLED = 'canceled';

    public static function comeBack(): bool
    {
        return (bool) app(Policy::class)->get(self::RULE);
    }

    /**
     * Narrows a count over orders to the ones that use a coupon up.
     *
     * @template TQuery of Builder
     * @param TQuery $orders
     * @return TQuery
     */
    public static function leaveOut(mixed $orders): mixed
    {
        return self::comeBack() ? $orders->where('order_status', '!=', self::CANCELLED) : $orders;
    }

    /**
     * The checkouts of one coupon that were cancelled as a whole, named as the ledger names them.
     *
     * @param Closure(object): string $checkoutOf
     * @return list<string>
     */
    public static function checkoutsOf(?string $couponCode, Closure $checkoutOf): array
    {
        if ($couponCode === null || !self::comeBack()) {
            return [];
        }

        $orders = DB::table('orders')->where('coupon_code', $couponCode);
        $cancelled = (clone $orders)->where('order_status', self::CANCELLED)->get(['id', 'order_group_id'])->map($checkoutOf)->unique();

        if ($cancelled->isEmpty()) {
            return [];
        }

        $alive = $orders->where('order_status', '!=', self::CANCELLED)->whereIn('order_group_id', $cancelled->all())->pluck('order_group_id');

        return $cancelled->diff($alive)->values()->all();
    }
}
