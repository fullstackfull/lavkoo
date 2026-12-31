<?php

namespace App\Services\Catalog\Works;

use App\Models\Product;
use App\Models\ProductWork;
use App\Models\ProductWorkLine;
use App\Services\Marketplace\InventoryService;
use App\Services\Marketplace\ShelfCountedByHand;
use App\Services\Marketplace\UnitsPromisedToOrders;

/** More, fewer, or so many pieces of many products. Every piece that comes or goes has its line in the ledger of the stock, as if it had been counted by hand. */
final class WorkOnStock implements KindOfWork
{
    public const MODES = ['up', 'down', 'set'];

    /** The place of the count of a product that is one thing. */
    public const ITSELF = '';

    public function __construct(private readonly InventoryService $inventory, private readonly UnitsPromisedToOrders $promises)
    {
    }

    public function do(ProductWork $work, ProductWorkLine $line): array
    {
        $product = Product::withoutGlobalScopes()->whereKey($line->product_id)->lockForUpdate()->first();
        if (!$product) {
            return ['ok' => false, 'reason' => 'bulk_reason_product_not_found'];
        }

        $plan = $this->plan(product: $product, settings: $work->settings);
        $reason = $plan['reason'] ?? $this->move(work: $work, productId: $product->id, from: $plan['before'], to: $plan['after'], reason: 'bulk_' . $work->settings['mode']);
        if ($reason !== null) {
            return ['ok' => false, 'reason' => $reason];
        }

        return ['ok' => true, 'change' => ['before' => $plan['before'], 'after' => $plan['after']]];
    }

    /** The pieces that came with it go again and those that went come back; what was sold in between stays sold. */
    public function takeBack(ProductWork $work, ProductWorkLine $line): array
    {
        $reason = $this->move(work: $work, productId: $line->product_id, from: $line->change['after'], to: $line->change['before'], reason: 'bulk_taken_back');

        return ['ok' => $reason === null, 'reason' => $reason];
    }

    /**
     * @param array{mode: string, value: float|int|string} $settings
     * @return array{before: array<string, int>, after: array<string, int>, reason: ?string}
     */
    public function plan(Product $product, array $settings): array
    {
        $value = (int) $settings['value'];
        $before = $this->piecesOf(product: $product);
        $after = array_map(static fn (int $pieces): int => match ($settings['mode']) {
            'up' => $pieces + $value,
            'down' => $pieces - $value,
            default => $value,
        }, $before);

        return ['before' => $before, 'after' => $after, 'reason' => match (true) {
            $product->product_type === 'digital' => 'a_file_is_not_counted',
            min($after) < 0 => 'bulk_reason_adjustment_would_make_stock_negative',
            $this->isBelowWhatIsHeld(product: $product, before: $before, after: $after) => ShelfCountedByHand::BELOW_WHAT_IS_HELD,
            default => null,
        }];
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

    /** @return array<string, int> */
    private function piecesOf(Product $product): array
    {
        $kinds = json_decode((string) $product->getRawOriginal('variation'), true);
        $counted = array_column(is_array($kinds) ? array_filter($kinds, static fn (mixed $kind): bool => isset($kind['type'])) : [], 'qty', 'type');

        return $counted === [] ? [self::ITSELF => (int) $product->current_stock] : array_map(intval(...), $counted);
    }

    /**
     * @param array<string, int> $from
     * @param array<string, int> $to
     */
    private function move(ProductWork $work, int $productId, array $from, array $to, string $reason): ?string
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
}
