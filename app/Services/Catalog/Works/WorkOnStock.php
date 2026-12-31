<?php

namespace App\Services\Catalog\Works;

use App\Models\Product;
use App\Models\ProductWork;
use App\Models\ProductWorkLine;

/** More, fewer, or so many pieces of many products. Every piece that comes or goes has its line in the ledger of the stock, as if it had been counted by hand. */
final class WorkOnStock implements KindOfWork
{
    public const MODES = ['up', 'down', 'set'];

    public function __construct(private readonly PiecesOfAProduct $pieces)
    {
    }

    public function do(ProductWork $work, ProductWorkLine $line): array
    {
        $product = Product::withoutGlobalScopes()->whereKey($line->product_id)->lockForUpdate()->first();
        if (!$product) {
            return ['ok' => false, 'reason' => 'bulk_reason_product_not_found'];
        }

        $plan = $this->plan(product: $product, settings: $work->settings);
        $reason = $plan['reason'] ?? $this->pieces->move(work: $work, productId: $product->id, from: $plan['before'], to: $plan['after'], reason: 'bulk_' . $work->settings['mode']);
        if ($reason !== null) {
            return ['ok' => false, 'reason' => $reason];
        }

        return ['ok' => true, 'change' => ['before' => $plan['before'], 'after' => $plan['after']]];
    }

    /** The pieces that came with it go again and those that went come back; what was sold in between stays sold. */
    public function takeBack(ProductWork $work, ProductWorkLine $line): array
    {
        $reason = $this->pieces->move(work: $work, productId: $line->product_id, from: $line->change['after'], to: $line->change['before'], reason: 'bulk_taken_back');

        return ['ok' => $reason === null, 'reason' => $reason];
    }

    /**
     * @param array{mode: string, value: float|int|string} $settings
     * @return array{before: array<string, int>, after: array<string, int>, reason: ?string}
     */
    public function plan(Product $product, array $settings): array
    {
        $value = (int) $settings['value'];
        $before = $this->pieces->of(product: $product);
        $after = array_map(static fn (int $pieces): int => match ($settings['mode']) {
            'up' => $pieces + $value,
            'down' => $pieces - $value,
            default => $value,
        }, $before);

        return ['before' => $before, 'after' => $after, 'reason' => $this->pieces->whyNot(product: $product, before: $before, after: $after)];
    }
}
