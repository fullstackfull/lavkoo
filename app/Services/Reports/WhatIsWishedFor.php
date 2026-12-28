<?php

namespace App\Services\Reports;

use App\Models\Wishlist;
use Illuminate\Database\Eloquent\Builder;

/** What the customers keep in their wish lists: how often, how many goods, how many of those are not to be had, and which are waited for most. */
final class WhatIsWishedFor
{
    /**
     * @param Builder $products the goods as they are asked for, each with the count of its wishes, already narrowed to who reads them
     * @return array{wishes: int, goods: int, notToBeHad: int, most: list<array{product: mixed, wishes: int, share: float}>}
     */
    public static function of(Builder $products, int $many = 7): array
    {
        $wished = (clone $products)->withoutEagerLoads()->reorder()->whereHas('wishList');
        $most = (clone $wished)->orderByDesc('wish_list_count')->orderByDesc('id')->limit($many)->get();
        $first = max(1, (int) $most->max('wish_list_count'));

        return [
            'wishes' => Wishlist::query()->whereIn('product_id', (clone $products)->withoutEagerLoads()->reorder()->select('products.id'))->count(),
            'goods' => (clone $wished)->count(),
            'notToBeHad' => (clone $wished)->where('product_type', 'physical')->where('current_stock', '<=', 0)->count(),
            'most' => $most->toBase()->map(static fn (mixed $product): array => [
                'product' => $product, 'wishes' => (int) $product->wish_list_count, 'share' => round($product->wish_list_count / $first, 3),
            ])->all(),
        ];
    }
}
