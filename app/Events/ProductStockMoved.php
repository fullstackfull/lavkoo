<?php

namespace App\Events;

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

    public static function tell(int|string $productId, int $before, int $after): void
    {
        if ($before !== $after) {
            DB::afterCommit(static fn () => event(new self(productId: (int) $productId, before: $before, after: $after)));
        }
    }
}
