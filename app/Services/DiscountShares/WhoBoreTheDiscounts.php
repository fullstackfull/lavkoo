<?php

namespace App\Services\DiscountShares;

use App\Models\Order;
use App\Models\OrderDiscountShare;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the platform and the shop bore of the coupon and of the sets of an order, for everything that settles or reports it.
 *
 * An order that has a record is answered from it. One that has none was placed before discounts were recorded, or at a till, and is answered as it always was: its
 * coupon is whole with whom the order names, and its sets are the platform's own.
 */
class WhoBoreTheDiscounts
{
    /** @return array{coupon: array{platform: float, shop: float}, set: array{platform: float, shop: float}} */
    public function of(Order $order): array
    {
        $shares = $this->sharesOf([$order->id])[$order->id] ?? [];

        return [
            DiscountTerms::COUPON => $shares[DiscountTerms::COUPON] ?? $this->asTheOrderNamesIt($order),
            DiscountTerms::SET => $shares[DiscountTerms::SET] ?? ['platform' => 0.0, 'shop' => 0.0],
        ];
    }

    /**
     * @param list<int|string> $orderIds
     * @return array<int, array<string, array{platform: float, shop: float}>> by order and by source, for the orders that have a record
     */
    public function sharesOf(array $orderIds): array
    {
        if (!self::tableExists() || $orderIds === []) {
            return [];
        }

        $shares = [];
        $rows = OrderDiscountShare::query()->inForce()->whereIn('order_id', $orderIds)
            ->groupBy('order_id', 'source')
            ->selectRaw('order_id, source, SUM(platform_amount) as platform, SUM(shop_amount) as shop')
            ->toBase()->get();
        foreach ($rows as $row) {
            $shares[(int) $row->order_id][$row->source] = ['platform' => (float) $row->platform, 'shop' => (float) $row->shop];
        }

        return $shares;
    }

    /**
     * One party's part of the coupon and the sets of an order less what refunds took back of it, as SQL over a query that has `orders` in it: the same answer as
     * {@see of} for a report that adds up more orders than it can load.
     */
    public static function borneBySql(string $party): Expression
    {
        $column = $party === DiscountTerms::PLATFORM ? 'platform_amount' : 'shop_amount';
        $bearer = DiscountTerms::BEARER_OF[$party];
        $asNamed = "CASE WHEN orders.coupon_discount_bearer = '{$bearer}' THEN COALESCE(orders.discount_amount, 0) ELSE 0 END";
        if (!self::tableExists()) {
            return DB::raw($asNamed);
        }

        $inForce = 'FROM order_discount_shares WHERE order_discount_shares.order_id = orders.id AND order_discount_shares.replaced_at IS NULL';

        return DB::raw("(CASE WHEN EXISTS (SELECT 1 {$inForce}) THEN (SELECT SUM(order_discount_shares.{$column}) {$inForce}) ELSE {$asNamed} END)");
    }

    /** @return array{platform: float, shop: float} */
    private function asTheOrderNamesIt(Order $order): array
    {
        $discount = (float) $order->discount_amount;

        return match ($order->coupon_discount_bearer) {
            DiscountTerms::BEARER_OF[DiscountTerms::PLATFORM] => ['platform' => $discount, 'shop' => 0.0],
            DiscountTerms::BEARER_OF[DiscountTerms::SHOP] => ['platform' => 0.0, 'shop' => $discount],
            default => ['platform' => 0.0, 'shop' => 0.0],
        };
    }

    private static function tableExists(): bool
    {
        return Schema::hasTable('order_discount_shares');
    }
}
