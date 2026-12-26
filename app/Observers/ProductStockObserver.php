<?php

namespace App\Observers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Marketplace\InventoryService;

/**
 * Writes down the stock a product is listed with and every count typed over it, whichever form it came from.
 *
 * What takes units off for a sale, gives them back or receives them writes to the table without the model and keeps its own line, so nothing is written twice.
 */
class ProductStockObserver
{
    public function __construct(private readonly InventoryService $inventory)
    {
    }

    public function created(Product $product): void
    {
        $this->write(product: $product, type: StockMovement::TYPE_RECEIPT, change: (int) $product->current_stock, reason: null);
    }

    public function updated(Product $product): void
    {
        if ($product->wasChanged('current_stock') && $product->getOriginal('product_type') !== 'digital') {
            $this->write(product: $product, type: StockMovement::TYPE_ADJUSTMENT, change: (int) $product->current_stock - (int) $product->getOriginal('current_stock'), reason: 'count_correction');
        }
    }

    private function write(Product $product, string $type, int $change, ?string $reason): void
    {
        if ($change === 0 || ($product->product_type ?? 'physical') !== 'physical') {
            return;
        }

        $this->inventory->recordWhatAPersonCounted(product: $product, type: $type, change: $change, reason: $reason);
    }
}
