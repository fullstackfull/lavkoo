<?php

namespace App\Services\Reports;

use Illuminate\Support\Collection;

/** The goods that went over the counter most, by the pieces that arrived, each as high as its share beside the first; of two that sold alike the newer stands first. */
final class WhatSellsMost
{
    /** @return list<array{product: mixed, pieces: int, share: float}> */
    public static function of(Collection $products, int $many = 8): array
    {
        $counted = $products
            ->map(static fn (mixed $product): array => ['product' => $product, 'pieces' => (int) collect(data_get($product, 'orderDetails'))->sum('delivered_quantity')])
            ->filter(static fn (array $line): bool => $line['pieces'] > 0)
            ->sortBy([['pieces', 'desc'], ['product.id', 'desc']])
            ->take($many)
            ->values();
        $most = max(1, (int) $counted->max('pieces'));

        return $counted->map(static fn (array $line): array => [...$line, 'share' => round($line['pieces'] / $most * 100, 2)])->all();
    }
}
