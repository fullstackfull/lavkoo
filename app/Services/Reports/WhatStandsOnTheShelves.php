<?php

namespace App\Services\Reports;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** How the goods of a list stand on their shelves, and which of them run out next. A level is measured against the least the shop wants to have. */
final class WhatStandsOnTheShelves
{
    /**
     * @param Builder $products the list as it is asked for, already narrowed to who reads it
     * @return array{inStock: int, soonOut: int, out: int, next: Collection<int, array{product: mixed, level: float}>}
     */
    public static function of(Builder $products, int $least, int $many = 7): array
    {
        $counted = (clone $products)->reorder()->toBase()
            ->selectRaw('SUM(CASE WHEN current_stock <= 0 THEN 1 ELSE 0 END) as gone, SUM(CASE WHEN current_stock > 0 AND current_stock < ? THEN 1 ELSE 0 END) as low, COUNT(*) as counted', [$least])
            ->first();
        $next = (clone $products)->reorder()->where('current_stock', '>', 0)->where('current_stock', '<', $least)->orderBy('current_stock')->orderBy('id')->limit($many)->get();

        return [
            'inStock' => (int) $counted->counted - (int) $counted->gone - (int) $counted->low,
            'soonOut' => (int) $counted->low,
            'out' => (int) $counted->gone,
            'next' => $next->toBase()->map(static fn (mixed $product): array => ['product' => $product, 'level' => round($product->current_stock / max(1, $least), 3)]),
        ];
    }
}
