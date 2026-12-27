<?php

namespace App\Services\Admin\Reports;

use App\Models\Order;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Fluent;

/**
 * An order as a report over many thousands of them reads it: what an earning report counts of its row, each number as {@see Order} casts it, and nothing that is
 * loaded or worked out when it is asked for. A year of 18,000 sales is read several times by one report, and as whole models most of its time went into the reading.
 */
class SaleRow extends Fluent
{
    private const COUNTED = [
        'id', 'seller_id', 'seller_is', 'order_amount', 'refer_and_earn_discount', 'total_tax_amount', 'shipping_cost', 'admin_commission',
        'discount_type', 'discount_amount', 'coupon_discount_bearer', 'free_delivery_bearer', 'is_shipping_free', 'extra_discount',
        'shipping_responsibility',
    ];

    private const MONEY_OF_THE_SALE = ['currency_code', 'currency_rate'];

    private const NUMBERS = ['float', 'integer', 'boolean'];

    /**
     * @param string|null $period the part of the date a chart sorts its rows by, as SQL
     * @return Collection<int, self>
     */
    public static function allOf(Builder $sales, ?string $period = null): Collection
    {
        $columns = [...self::COUNTED, ...(Schema::hasColumns('orders', self::MONEY_OF_THE_SALE) ? self::MONEY_OF_THE_SALE : [])];
        $numbers = array_filter($sales->getModel()->getCasts(), static fn (string $type): bool => in_array($type, self::NUMBERS, strict: true));
        $numbers = array_intersect_key($numbers, array_flip($columns));
        $rows = $sales->select($columns)->when($period, static fn (Builder $query, string $expression): Builder => $query->selectRaw($expression))
            ->toBase()->get();

        return $rows->map(static function (object $row) use ($numbers): self {
            foreach ($numbers as $column => $type) {
                if ($row->{$column} !== null) {
                    settype($row->{$column}, $type);
                }
            }

            return new self($row);
        });
    }
}
