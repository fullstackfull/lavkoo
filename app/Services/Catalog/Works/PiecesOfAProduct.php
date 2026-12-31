<?php

namespace App\Services\Catalog\Works;

use App\Models\Product;
use App\Models\ProductWork;
use App\Services\Marketplace\InventoryService;
use App\Services\Marketplace\ShelfCountedByHand;
use App\Services\Marketplace\UnitsPromisedToOrders;

/** The count of a product, or of each of its kinds, as a work on many products reads and moves it: with a line in the ledger of the stock for each piece. */
final class PiecesOfAProduct
{
    /** The place of the count of a product that is one thing. */
    public const ITSELF = '';

    public function __construct(private readonly InventoryService $inventory, private readonly UnitsPromisedToOrders $promises)
    {
    }

    /** @return array<string, int> */
    public function of(Product $product): array
    {
        $kinds = json_decode((string) $product->getRawOriginal('variation'), true);
        $counted = array_column(is_array($kinds) ? array_filter($kinds, static fn (mixed $kind): bool => isset($kind['type'])) : [], 'qty', 'type');

        return $counted === [] ? [self::ITSELF => (int) $product->current_stock] : array_map(intval(...), $counted);
    }

    /**
     * @param array<string, int> $before
     * @param array<string, int> $after
     */
    public function whyNot(Product $product, array $before, array $after): ?string
    {
        return match (true) {
            $product->product_type === 'digital' => 'a_file_is_not_counted',
            min($after) < 0 => 'bulk_reason_adjustment_would_make_stock_negative',
            $this->isBelowWhatIsHeld(product: $product, before: $before, after: $after) => ShelfCountedByHand::BELOW_WHAT_IS_HELD,
            default => null,
        };
    }

    /**
     * @param array<string, int> $from
     * @param array<string, int> $to
     */
    public function move(ProductWork $work, int $productId, array $from, array $to, string $reason): ?string
    {
        foreach ($to as $kind => $pieces) {
            $delta = $pieces - $from[$kind];
            if ($delta === 0) {
                continue;
            }
            $answer = $this->inventory->adjust(
                productId: $productId, delta: $delta, reason: $reason, note: '#' . $work->id,
                by: $work->seller_id ?? $work->admin_id, byType: $work->seller_id ? 'seller' : 'admin', variant: $kind === self::ITSELF ? null : (string) $kind,
            );
            if (!$answer['ok']) {
                return 'bulk_reason_' . $answer['reason'];
            }
        }

        return null;
    }

    /**
     * @param array<string, int> $before
     * @param array<string, int> $after
     */
    private function isBelowWhatIsHeld(Product $product, array $before, array $after): bool
    {
        if (array_sum($after) >= array_sum($before)) {
            return false;
        }
        $held = $this->promises->of(product: $product);

        return array_sum($after) < array_sum($held)
            || array_filter($after, static fn (int $pieces, string|int $kind): bool => $pieces < $before[$kind] && $pieces < ($held[$kind] ?? 0), ARRAY_FILTER_USE_BOTH) !== [];
    }
}
