<?php

namespace App\Services\DiscountShares;

use App\Models\OrderDiscountShare;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use WeakMap;

/**
 * What the platform and the shop bore of the coupon and of the sets of an order, for everything that settles or reports it.
 *
 * An order that has a record is answered from it. One that has none was placed before discounts were recorded, or at a till, and is answered as it always was: its
 * coupon is whole with whom the order names, and its sets are the platform's own. An order is a row of `orders` in any shape a report holds it in.
 */
#[Scoped]
class WhoBoreTheDiscounts
{
    private const NOTHING = ['platform' => 0.0, 'shop' => 0.0];

    /** @var WeakMap<object, array<string, array{platform: float, shop: float}>> what a report has read ahead */
    private WeakMap $readAhead;

    public function __construct()
    {
        $this->readAhead = new WeakMap();
    }

    /** @return array{coupon: array{platform: float, shop: float}, set: array{platform: float, shop: float}} */
    public function of(object $order): array
    {
        $shares = $this->recordOf($order);

        return [
            DiscountTerms::COUPON => $shares[DiscountTerms::COUPON] ?? $this->asTheOrderNamesIt($order),
            DiscountTerms::SET => $shares[DiscountTerms::SET] ?? self::NOTHING,
        ];
    }

    /**
     * The same for a report, which counts what an in-house order gave away as the platform's own whoever its coupon names.
     *
     * @return array{coupon: array{platform: float, shop: float}, set: array{platform: float, shop: float}}
     */
    public function asReported(object $order): array
    {
        $borne = $this->of($order);

        return $order->seller_is !== 'admin' ? $borne : array_map(
            fn (array $parts): array => ['platform' => $parts['platform'] + $parts['shop'], 'shop' => 0.0],
            $borne,
        );
    }

    /** What one party bore of the coupon and the sets of an order together, as a report counts it. */
    public function borneBy(object $order, string $party): float
    {
        $borne = $this->asReported($order);

        return $borne[DiscountTerms::COUPON][$party] + $borne[DiscountTerms::SET][$party];
    }

    public function isRecorded(object $order): bool
    {
        return $this->recordOf($order) !== [];
    }

    /** @return array<string, array{platform: float, shop: float}> by source, nothing for an order without a record */
    public function recordedOf(object $order): array
    {
        return $this->recordOf($order);
    }

    /**
     * Reads the records of many orders at once, so that a report asks for each of them without a query of its own.
     *
     * @param iterable<object> $orders
     */
    public function read(iterable $orders): void
    {
        $orders = collect($orders);
        $shares = $this->sharesOf($orders->pluck('id')->filter()->values()->all());
        foreach ($orders as $order) {
            $this->readAhead[$order] = $shares[$order->id ?? 0] ?? [];
        }
    }

    /** Narrows a list of orders to those a party bore a recorded part of, beside whatever the list already asks. */
    public static function orBorneInPartBy(Builder $orders, string $party): Builder
    {
        $column = $party === DiscountTerms::PLATFORM ? 'platform_amount' : 'shop_amount';

        return !self::tableExists() ? $orders : $orders->orWhereIn(
            'id',
            OrderDiscountShare::query()->inForce()->where($column, '>', 0)->select('order_id'),
        );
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
     * One party's part of the coupon and the sets of an order as SQL over a query that has `orders` in it: the same answer as {@see of}, for a chart that adds up
     * more orders than it can load.
     */
    public static function borneBySql(string $party): string
    {
        $column = $party === DiscountTerms::PLATFORM ? 'platform_amount' : 'shop_amount';
        $bearer = DiscountTerms::BEARER_OF[$party];
        $asNamed = "CASE WHEN orders.coupon_discount_bearer = '{$bearer}' THEN COALESCE(orders.discount_amount, 0) ELSE 0 END";
        if (!self::tableExists()) {
            return $asNamed;
        }

        $inForce = 'FROM order_discount_shares WHERE order_discount_shares.order_id = orders.id AND order_discount_shares.replaced_at IS NULL';

        return "(CASE WHEN EXISTS (SELECT 1 {$inForce}) THEN (SELECT SUM(order_discount_shares.{$column}) {$inForce}) ELSE {$asNamed} END)";
    }

    /** @return array<string, array{platform: float, shop: float}> */
    private function recordOf(object $order): array
    {
        $orderId = $order->id ?? null;

        return $this->readAhead[$order] ?? ($orderId === null ? [] : $this->sharesOf([$orderId])[$orderId] ?? []);
    }

    /** @return array{platform: float, shop: float} */
    private function asTheOrderNamesIt(object $order): array
    {
        $discount = (float) $order->discount_amount;

        return match ($order->coupon_discount_bearer) {
            DiscountTerms::BEARER_OF[DiscountTerms::PLATFORM] => ['platform' => $discount, 'shop' => 0.0],
            DiscountTerms::BEARER_OF[DiscountTerms::SHOP] => ['platform' => 0.0, 'shop' => $discount],
            default => self::NOTHING,
        };
    }

    private static function tableExists(): bool
    {
        return Schema::hasTable('order_discount_shares');
    }
}
