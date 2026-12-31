<?php

namespace App\Observers;

use App\Models\Product;
use App\Services\CustomerMessages\StockCameBack;
use Illuminate\Support\Facades\DB;

/** A shelf that fills again by a saved model; the writers that move the stock without one say so themselves, {@see StockCameBack::productStockMoved()}. */
class ProductCameBackObserver
{
    public function __construct(private readonly StockCameBack $stock)
    {
    }

    public function updated(Product $product): void
    {
        $isFilled = $product->wasChanged('current_stock') && (int) $product->getOriginal('current_stock') <= 0;

        if (!$product->wasRecentlyCreated && (int) $product->current_stock > 0 && ($isFilled || $product->wasChanged('variation'))) {
            DB::afterCommit(fn () => $this->stock->lookQuietly(productId: (int) $product->id));
        }
    }
}
