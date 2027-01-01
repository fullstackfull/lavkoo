<?php

namespace App\Services\Catalogue;

use App\Models\Product;
use App\Models\StockClearanceProduct;
use Illuminate\Database\Eloquent\Builder;

/**
 * The price a customer reads on a product is the one after its discount, so that is the one a list "from the cheapest" goes by, and the one
 * a price is asked for by. The rule is getProductPriceByType()'s: the discount of a running clearance sale stands in the place of the
 * product's own. It is always the price everybody pays: a list is in one order for everybody, and nothing that leaves the shop names the price of a group.
 */
final class PriceAfterDiscount
{
    public static function of(Product $product): float
    {
        return (float) getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'value', isPublic: true);
    }

    public static function sort(Builder $products, string $direction): Builder
    {
        [$price, $bindings] = self::written();

        return $products->orderByRaw($price . ($direction === 'desc' ? ' desc' : ' asc'), $bindings);
    }

    public static function sortByNearness(Builder $products, float $to): Builder
    {
        [$price, $bindings] = self::written();

        return $products->orderByRaw("ABS(ROUND($price, 4) - (? + 0))", [...$bindings, round($to, 4)]);
    }

    /** Only the products whose price lies between the two, in the shop's own money; an end that is not given narrows nothing. */
    public static function between(Builder $products, float|int|null $from, float|int|null $to): Builder
    {
        [$price, $bindings] = self::written();
        foreach (array_filter(['>=' => $from, '<=' => $to], static fn (float|int|null $end): bool => $end !== null) as $side => $end) {
            $products->whereRaw("ROUND($price, 4) $side (? + 0)", [...$bindings, round($end, 4)]);
        }

        return $products;
    }

    /** @return array{lowest: float|null, highest: float|null} the ends of the prices of these products */
    public static function endsOf(Builder $products): array
    {
        [$price, $bindings] = self::written();
        $ends = (clone $products)->withoutEagerLoads()->reorder()->select([])->selectRaw("MIN($price) as lowest, MAX($price) as highest", [...$bindings, ...$bindings])->toBase()->first();

        return ['lowest' => $ends?->lowest === null ? null : (float) $ends->lowest, 'highest' => $ends?->highest === null ? null : (float) $ends->highest];
    }

    /** @return array{0: string, 1: array<int, mixed>} the price as the database reads it, and what is bound in it */
    private static function written(): array
    {
        $clearance = StockClearanceProduct::active()->whereColumn('stock_clearance_products.product_id', 'products.id')->limit(1)
            ->selectRaw("CASE WHEN stock_clearance_products.discount_type = 'percentage' THEN products.unit_price * stock_clearance_products.discount_amount / 100 ELSE stock_clearance_products.discount_amount END");

        return [
            '(products.unit_price - COALESCE((' . $clearance->toSql() . "), CASE products.discount_type WHEN 'percent' THEN products.unit_price * products.discount / 100 WHEN 'flat' THEN products.discount ELSE 0 END))",
            $clearance->getBindings(),
        ];
    }
}
