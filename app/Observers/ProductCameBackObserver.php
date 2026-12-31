<?php

namespace App\Observers;

use App\Events\ProductStockMoved;
use App\Models\Product;
use App\Services\CustomerMessages\StockCameBack;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Both ways a shelf fills again: a saved model, and the writers that move the stock without one. What only becomes visible again is found by the hourly sweep. */
class ProductCameBackObserver
{
    public function __construct(private readonly StockCameBack $stock)
    {
    }

    public function updated(Product $product): void
    {
        $isFilled = $product->wasChanged('current_stock') && (int) $product->getOriginal('current_stock') <= 0;

        if (!$product->wasRecentlyCreated && (int) $product->current_stock > 0 && ($isFilled || $product->wasChanged('variation'))) {
            DB::afterCommit(fn () => $this->look(productId: (int) $product->id));
        }
    }

    public function productStockMoved(ProductStockMoved $event): void
    {
        if ($event->after > max(0, $event->before)) {
            $this->look(productId: $event->productId);
        }
    }

    /** Whoever fills a shelf is not held up by a notice that could not be written: the sweep of the hour finds it. */
    private function look(int $productId): void
    {
        try {
            $this->stock->look(productId: $productId);
        } catch (Throwable $failure) {
            report($failure);
        }
    }
}
