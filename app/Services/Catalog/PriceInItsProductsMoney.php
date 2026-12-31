<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Services\Catalogue\PostedProductFigures;

/** A price between the figure the product keeps and the one a person reads and types, in the money of the market the product stands in. */
final class PriceInItsProductsMoney
{
    public static function shown(Product $product, float|int|string|null $stored): float
    {
        return withinTheMarketOfProduct(product: $product, callback: static fn (): float => (float) usdToDefaultCurrency(amount: (float) $stored));
    }

    public static function stored(Product $product, float|int|string $typed): float
    {
        return withinTheMarketOfProduct(product: $product, callback: static fn (): float => (float) PostedProductFigures::asStored(converted: currencyConverter(amount: $typed)));
    }
}
