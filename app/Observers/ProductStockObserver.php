<?php

namespace App\Observers;

use App\Events\ProductStockMoved;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Catalog\ReorderPoint;
use App\Services\Catalog\ShelfNews;
use App\Services\Marketplace\Batches\BatchesFollowTheStock;
use App\Services\Marketplace\Batches\StockCause;
use App\Services\Marketplace\InventoryService;
use Illuminate\Support\Facades\DB;

/**
 * Writes down the stock a product is listed with and every count typed over it, whichever form it came from.
 *
 * What takes units off for a sale, gives them back or receives them writes to the table without the model and keeps its own line, so nothing is written twice.
 */
class ProductStockObserver
{
    public function __construct(private readonly InventoryService $inventory, private readonly ShelfNews $news, private readonly BatchesFollowTheStock $batches)
    {
    }

    public function created(Product $product): void
    {
        $this->write(product: $product, type: StockMovement::TYPE_RECEIPT, change: (int) $product->current_stock, reason: null);
        $this->batches->follow(productId: $product->id, cause: StockCause::receipt(), before: 0);
        $this->tell(product: $product, before: 0);
    }

    public function updated(Product $product): void
    {
        if ($product->wasChanged('current_stock') && $product->getOriginal('product_type') !== 'digital') {
            $this->write(product: $product, type: StockMovement::TYPE_ADJUSTMENT, change: (int) $product->current_stock - (int) $product->getOriginal('current_stock'), reason: 'count_correction');
        }
        if ($product->wasChanged(['current_stock', 'variation'])) {
            $this->batches->follow(productId: $product->id, before: (int) $product->getOriginal('current_stock'));
        }
        if ($product->wasChanged(['current_stock', 'variation', 'status', 'request_status', ReorderPoint::COLUMN])) {
            $this->tell(product: $product, before: $product->wasChanged('current_stock') ? (int) $product->getOriginal('current_stock') : 0);
        }
    }

    private function tell(Product $product, int $before): void
    {
        $moved = new ProductStockMoved(productId: (int) $product->id, before: $before, after: (int) $product->current_stock);
        DB::afterCommit(fn () => $this->news->heard($moved));
    }

    private function write(Product $product, string $type, int $change, ?string $reason): void
    {
        if ($change === 0 || ($product->product_type ?? 'physical') !== 'physical') {
            return;
        }

        $this->inventory->recordWhatAPersonCounted(product: $product, type: $type, change: $change, reason: $reason);
    }
}
