<?php

namespace App\Events;

use App\Models\Product;
use App\Services\Marketplace\Batches\BatchesFollowTheStock;
use App\Services\Marketplace\Batches\StockCause;
use Illuminate\Support\Facades\DB;

/**
 * The shelf of a product holds another number than before, by a writer that changes the row without its model: a sale, a receipt, a return, a correction, a figure of a warehouse. A saved model
 * tells its own observers.
 */
final readonly class ProductStockMoved
{
    public function __construct(public int $productId, public int $before, public int $after)
    {
    }

    /** The product as it stands after the move, read once for everybody who hears of it. */
    public function product(): ?Product
    {
        return once(fn (): ?Product => Product::withoutGlobalScopes()->find($this->productId));
    }

    /** Said inside the transaction that moved the shelf and after it did, so that the batches move with it or not at all. */
    public static function tell(int|string $productId, int $before, int $after, ?StockCause $cause = null): void
    {
        app(BatchesFollowTheStock::class)->follow(productId: $productId, cause: $cause, before: $before);
        if ($before !== $after) {
            DB::afterCommit(static fn () => event(new self(productId: (int) $productId, before: $before, after: $after)));
        }
    }
}
