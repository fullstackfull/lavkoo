<?php

namespace App\Services\Coupon;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The uses of coupons from before the ledger was kept, read back from the orders that carry them.
 *
 * The ledger ({@see CouponRedemption}) begins empty on the day `gcc.coupons.limits.enabled` is switched on. A customer's own limit does not
 * depend on this, because it is counted from the orders as well; a coupon's total cap and its budget do, and until this has been written
 * they count only what was redeemed since.
 *
 * It counts what the platform has always counted, a cancelled order included. An order whose code names no coupon any more, or one made
 * after that order, is counted apart and never written: whose use it was is not known. An order that records no store is written without
 * one and is read as the default store's, so `gcc:storefront:backfill-saudi` runs before anybody changes which store that is.
 */
final class PastCouponUses
{
    private const ORDERS_AT_A_TIME = 500;

    /** Whether there is a ledger to write to: its migration has run. */
    public function canBeKept(): bool
    {
        return Schema::hasTable(CouponRedemption::TABLE);
    }

    /**
     * @return array{recorded: int, waiting: int, written: int, of_no_coupon: int} checkouts already in the ledger, those that are not, how
     *     many of these were written now, and the orders whose coupon is not known
     */
    public function count(bool $write): array
    {
        $done = ['recorded' => 0, 'waiting' => 0, 'written' => 0, 'of_no_coupon' => 0];
        $seen = [];

        DB::table('orders')
            ->whereNotNull('coupon_code')
            ->whereNotIn('coupon_code', ['', '0'])
            ->select([...CouponRedemption::orderColumns(), 'created_at'])
            ->chunkById(self::ORDERS_AT_A_TIME, function (Collection $orders) use ($write, &$done, &$seen): void {
                $coupons = DB::table('coupons')->whereIn('code', $orders->pluck('coupon_code')->unique())->get(['id', 'code', 'created_at'])
                    ->keyBy(static fn (object $coupon): string => strtolower($coupon->code));

                foreach ($orders as $order) {
                    $coupon = $coupons->get(strtolower($order->coupon_code));

                    if ($coupon === null || ($coupon->created_at !== null && $order->created_at < $coupon->created_at)) {
                        $done['of_no_coupon']++;
                        continue;
                    }

                    ['use' => $use, 'facts' => $facts] = CouponRedemption::rowOf(couponId: $coupon->id, order: $order);
                    $key = implode('/', $use);

                    if (isset($seen[$key])) {
                        continue;
                    }

                    $seen[$key] = true;

                    if (DB::table(CouponRedemption::TABLE)->where($use)->exists()) {
                        $done['recorded']++;
                        continue;
                    }

                    $done['waiting']++;

                    if ($write) {
                        // A checkout being placed at this moment writes its own row, and the unique key keeps one of the two.
                        $done['written'] += DB::table(CouponRedemption::TABLE)->insertOrIgnore(
                            $use + $facts + ['created_at' => $order->created_at, 'updated_at' => now()],
                        );
                    }
                }
            });

        return $done;
    }
}
