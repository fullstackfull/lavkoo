<?php

namespace App\Services\Banner;

use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Support\Collection;

/** The name of the product, category, shop or brand a banner leads to, or its address. One question per kind, however many banners there are. */
final class WhatABannerOpens
{
    private const KINDS = ['product' => Product::class, 'category' => Category::class, 'brand' => Brand::class, 'shop' => Shop::class];

    /**
     * @param Collection<int, Banner> $banners
     * @return array<int, string> by the id of the banner; empty for one whose goal is gone
     */
    public function namesOf(Collection $banners): array
    {
        $names = [];
        foreach (self::KINDS as $kind => $model) {
            $ids = $banners->where('resource_type', $kind)->pluck('resource_id')->filter()->unique()->values()->all();
            $names[$kind] = $ids === [] ? collect() : $model::query()->whereKey($ids)->get()->mapWithKeys(fn ($thing) => [$thing->getKey() => (string) $thing['name']]);
        }

        return $banners->mapWithKeys(fn (Banner $banner) => [
            $banner->id => $banner['resource_type'] === 'shop' && !$banner['resource_id']
                ? (string) getInHouseShopConfig(key: 'name')
                : ($names[$banner['resource_type']] ?? collect())->get($banner['resource_id'], $banner['resource_type'] === 'custom' ? (string) $banner['url'] : ''),
        ])->all();
    }
}
