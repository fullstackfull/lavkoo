<?php

namespace App\Services\Catalog;

use App\Events\ProductStockMoved;
use App\Models\Product;
use Throwable;

/** The house hears of a shelf of its own that runs low, whoever moved it. The customers who wait for it are {@see \App\Services\CustomerMessages\StockCameBack}'s. */
final class ShelfNews
{
    public function __construct(private readonly LowShelves $lowShelves)
    {
    }

    public function heard(ProductStockMoved $moved): void
    {
        try {
            $product = Product::withoutGlobalScopes()->find($moved->productId);
            if ($product === null || $product->product_type !== 'physical') {
                return;
            }

            $this->lowShelves->look(product: $product);
        } catch (Throwable $failure) {
            report($failure);    // the shelf has moved already and must not fail for its news
        }
    }
}
