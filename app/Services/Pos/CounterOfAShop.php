<?php

namespace App\Services\Pos;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Collection;

/** What belongs to the counter of one shop alone: the shelves it has goods on, and how the day at its counter stands. */
final class CounterOfAShop
{
    /** A sale that was given back or never came about is not one of the day. */
    private const NOT_SOLD = ['canceled', 'returned', 'failed'];

    /** Of the main categories of the platform, those in which this shop sells something of this kind. */
    public function shelves(int $sellerId, string $kind, Collection $categories): Collection
    {
        $filled = Product::query()->withOnly([])->active()->where(['added_by' => 'seller', 'user_id' => $sellerId, 'product_type' => $kind])->distinct()->pluck('category_id');

        return $categories->whereIn('id', $filled)->values();
    }

    /**
     * The sales of this counter since midnight. Money of two countries is never added up: there is one sum for each.
     *
     * @return array{many: int, sums: list<string>}
     */
    public function soldToday(int $sellerId): array
    {
        $sold = Order::query()->withOnly([])->toBase()
            ->where(['seller_is' => 'seller', 'seller_id' => $sellerId, 'order_type' => 'POS'])
            ->whereNotIn('order_status', self::NOT_SOLD)
            ->where('created_at', '>=', now()->startOfDay())
            ->groupBy('currency_code', 'currency_rate')
            ->selectRaw('currency_code, currency_rate, COUNT(*) AS many, SUM(order_amount) AS amount')
            ->get();

        return [
            'many' => (int) $sold->sum('many'),
            'sums' => $sold->groupBy('currency_code')->map(static function (Collection $ofOneMoney): string {
                $rate = (float) $ofOneMoney->last()->currency_rate ?: 1.0;
                $amount = $ofOneMoney->sum(static fn (object $row): float => $row->amount * ((float) $row->currency_rate ?: 1.0)) / $rate;

                return orderMoney(order: $ofOneMoney->last(), amount: $amount);
            })->values()->all(),
        ];
    }
}
