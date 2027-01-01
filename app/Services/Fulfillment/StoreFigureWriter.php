<?php

namespace App\Services\Fulfillment;

use App\Events\ProductStockMoved;
use App\Models\StockMovement;
use App\Services\Marketplace\InventoryService;
use Illuminate\Support\Facades\DB;

/**
 * Writes what may be sold of a product somebody else counts (a provider's warehouse, Odoo) into the store, with its movement and the word to whoever follows the shelf.
 * What the figure is was worked out by the caller, whose transaction holds the lock of the product; the same figure twice changes nothing the second time.
 */
class StoreFigureWriter
{
    public const UPDATED = 'updated';

    public const UNCHANGED = 'unchanged';

    public const UNSUPPORTED = 'unsupported';

    public function __construct(private readonly InventoryService $inventory)
    {
    }

    public function write(object $product, string $variantKey, int $available, string $reason, ?string $note = null, bool $rewritesWhatStands = false): string
    {
        $before = (int) $product->current_stock;
        $after = $available;
        $values = [];
        $variantChanged = false;

        if ($variantKey !== '') {
            $variations = json_decode((string) $product->variation, true) ?: [];
            $found = false;
            foreach ($variations as &$variation) {
                if (($variation['type'] ?? null) === $variantKey) {
                    // A variant without a price is not for sale; the provider having stock of it must not make it free.
                    $quantity = (float) ($variation['price'] ?? 0) > 0 ? $available : 0;
                    $variantChanged = $variantChanged || ($variation['qty'] ?? null) !== $quantity;
                    $variation['qty'] = $quantity;
                    $found = true;
                }
            }
            unset($variation);
            if (!$found) {
                return self::UNSUPPORTED;
            }
            $values['variation'] = json_encode($variations);
            $after = (int) array_sum(array_map(static fn (array $variation): int => (int) ($variation['qty'] ?? 0), $variations));
        }

        if ($after === $before && ($values === [] || (!$rewritesWhatStands && !$variantChanged))) {
            return self::UNCHANGED;
        }

        DB::table('products')->where('id', $product->id)->update($values + ['current_stock' => $after, 'updated_at' => now()]);
        ProductStockMoved::tell(productId: (int) $product->id, before: $before, after: $after);

        if ($after === $before) {
            return self::UNCHANGED;
        }
        $this->inventory->record(
            productId: $product->id,
            type: StockMovement::TYPE_ADJUSTMENT,
            qtyChange: $after - $before,
            balanceAfter: $after,
            reason: $reason,
            referenceType: $reason,
            note: $note,
        );

        return self::UPDATED;
    }
}
