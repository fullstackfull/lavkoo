<?php

namespace App\Services\Reports;

use App\Models\OrderDetail;
use App\Models\Product;
use Illuminate\Support\Collection;

/** The pieces of the platform's own shop that arrived at a customer: of each product, and of each main category as a part of the whole. */
final class WhatOurOwnShopSold
{
    /** @return array{pieces: int, ofProducts: Collection<int, int>, ofCategories: Collection<int, int>} */
    public static function counted(): array
    {
        $own = Product::query()->where('added_by', 'admin');
        $ofProducts = OrderDetail::query()
            ->where('delivery_status', 'delivered')
            ->whereIn('product_id', (clone $own)->select('id'))
            ->toBase()
            ->selectRaw('product_id, SUM(qty) as pieces')
            ->groupBy('product_id')
            ->pluck('pieces', 'product_id')
            ->map(static fn (mixed $pieces): int => (int) $pieces);
        $categoryOf = $own->whereIn('id', $ofProducts->keys())->toBase()->pluck('category_id', 'id');

        return [
            'pieces' => $ofProducts->sum(),
            'ofProducts' => $ofProducts,
            'ofCategories' => $ofProducts->groupBy(static fn (int $pieces, int $product): int => (int) ($categoryOf[$product] ?? 0), preserveKeys: true)
                ->map(static fn (Collection $pieces): int => $pieces->sum())->sortDesc(),
        ];
    }

    /**
     * The pans of a palette, row under row: each pan as wide as its part of its row and each row as high as its part of the whole, so a surface twice
     * as large is twice as much.
     *
     * @param Collection<int, int> $ofCategories
     * @return list<array{tall: float, pans: array<int, float>}>
     */
    public static function asAPalette(Collection $ofCategories, array $inARow = [2, 3, PHP_INT_MAX]): array
    {
        $whole = max(1, $ofCategories->sum());
        $rows = [];

        foreach ($inARow as $many) {
            $pans = $ofCategories->take($many);
            $ofCategories = $ofCategories->skip($many);
            if ($pans->isNotEmpty()) {
                $rows[] = ['tall' => round($pans->sum() / $whole * 100, 2), 'pans' => $pans->map(static fn (int $pieces): float => round($pieces / $pans->sum() * 100, 2))->all()];
            }
        }

        return $rows;
    }
}
