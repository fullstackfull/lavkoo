<?php

namespace App\Services\Marketplace;

use App\Models\Category;
use App\Models\Product;
use App\Models\Seller;
use App\Models\Shop;

/** What a commission rule can be about, found by its name: a product, a shop or a category. */
final class WhatARuleIsFor
{
    private const MOST = 8;

    /** @return list<array<string, mixed>> what somebody means who writes this */
    public static function meantBy(string $scope, string $words): array
    {
        $words = trim($words);
        if ($words === '') {
            return [];
        }
        $like = '%' . addcslashes($words, '%_\\') . '%';
        $number = ctype_digit($words) ? (int) $words : 0;

        return match ($scope) {
            CommissionEngine::SCOPE_PRODUCT => GoodsByNumber::meantBy(words: $words, most: self::MOST),
            CommissionEngine::SCOPE_VENDOR => self::shops(ids: Shop::query()->where('seller_id', '>', 0)
                ->where(static fn ($shop) => $shop->where('name', 'like', $like)->orWhere('seller_id', $number))
                ->orderBy('name')->limit(self::MOST)->pluck('seller_id')->all()),
            CommissionEngine::SCOPE_CATEGORY => self::categories(ids: Category::query()
                ->where(static fn ($category) => $category->where('name', 'like', $like)->orWhere('id', $number)
                    ->orWhereHas('translations', static fn ($name) => $name->where('key', 'name')->where('value', 'like', $like)))
                ->orderBy('position')->orderBy('name')->limit(self::MOST)->pluck('id')->all()),
            default => [],
        };
    }

    /** @return array<string, mixed>|null the one thing of this number, or nothing where there is none */
    public static function one(string $scope, int|string|null $id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }

        return match ($scope) {
            CommissionEngine::SCOPE_PRODUCT => GoodsByNumber::of(productIds: [$id])[$id] ?? null,
            CommissionEngine::SCOPE_VENDOR => Seller::query()->whereKey($id)->exists() ? self::shops(ids: [$id])[0] : null,
            CommissionEngine::SCOPE_CATEGORY => self::categories(ids: [$id])[0] ?? null,
            default => null,
        };
    }

    public static function exists(string $scope, int|string|null $id): bool
    {
        return match ($scope) {
            CommissionEngine::SCOPE_PRODUCT => Product::query()->whereKey($id)->exists(),
            default => self::one(scope: $scope, id: $id) !== null,
        };
    }

    /** @param list<int|string> $ids */
    private static function shops(array $ids): array
    {
        return collect(ShopsByName::of(sellerIds: $ids))
            ->map(static fn (array $shop, int $id): array => ['id' => $id, 'name' => $shop['name'], 'picture' => (string) $shop['logo']])->values()->all();
    }

    /** @param list<int|string> $ids */
    private static function categories(array $ids): array
    {
        return Category::query()->with('parent')->whereIn('id', $ids)->get()
            ->sortBy(static fn (Category $category): int|false => array_search($category->id, $ids, false))
            ->map(static fn (Category $category): array => ['id' => (int) $category->id, 'name' => (string) $category->name, 'market' => (string) $category->parent?->name])->values()->all();
    }
}
