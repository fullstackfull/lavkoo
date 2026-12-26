<?php

namespace App\Services\Catalogue;

use App\Models\Product;
use App\Models\StockClearanceProduct;
use Illuminate\Database\Eloquent\Builder;

/**
 * The price a customer reads on a product is the one after its discount, so that is the one a list "from the cheapest" goes by. The rule is
 * getProductPriceByType()'s: the discount of a running clearance sale stands in the place of the product's own.
 */
final class PriceAfterDiscount
{
    public static function of(Product $product): float
    {
        return (float) getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'value');
    }

    public static function sort(Builder $products, string $direction): Builder
    {
        $clearance = StockClearanceProduct::active()->whereColumn('stock_clearance_products.product_id', 'products.id')->limit(1)
            ->selectRaw("CASE WHEN stock_clearance_products.discount_type = 'percentage' THEN products.unit_price * stock_clearance_products.discount_amount / 100 ELSE stock_clearance_products.discount_amount END");

        return $products->orderByRaw(
            'products.unit_price - COALESCE((' . $clearance->toSql() . "), CASE products.discount_type WHEN 'percent' THEN products.unit_price * products.discount / 100 WHEN 'flat' THEN products.discount ELSE 0 END) "
            . ($direction === 'desc' ? 'desc' : 'asc'),
            $clearance->getBindings(),
        );
    }
}
