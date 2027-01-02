<?php

namespace App\Services\Marketplace;

use App\Models\Product;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontChoice;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the products of a page are called and how they look, read once for the whole page: these screens keep a product by its number, and nobody knows a product by
 * its number. Read through the model, so an employee of some countries is told nothing about the products of the others.
 */
final class GoodsByNumber
{
    private const COLUMNS = ['id', 'name', 'code', 'thumbnail', 'thumbnail_storage_type', 'current_stock', 'variation'];

    /**
     * @param iterable<int|string|null> $productIds
     * @return array<int, array{id: int, name: string, code: string, picture: string, stock: int, kinds: list<string>, market: string}>
     */
    public static function of(iterable $productIds): array
    {
        $ids = collect($productIds)->filter()->map(static fn (int|string $id): int => (int) $id)->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        return Product::query()->whereIn('id', $ids)->get(self::columns())->mapWithKeys(static fn (Product $product): array => [$product->id => self::told(product: $product)])->all();
    }

    /**
     * @param Builder<Product>|null $among the products it may be, and null for every one the reader sees
     * @return list<array{id: int, name: string, code: string, picture: string, stock: int, kinds: list<string>, market: string}> the products somebody means who writes this: a name, a code or the number itself
     */
    public static function meantBy(string $words, int $most, ?Builder $among = null): array
    {
        $words = trim($words);
        if ($words === '') {
            return [];
        }

        return self::named(products: $among ?? Product::query(), words: $words)
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [ctype_digit($words) ? (int) $words : 0])->orderBy('name')
            ->limit($most)->get(self::columns())->map(static fn (Product $product): array => self::told(product: $product))->values()->all();
    }

    /**
     * @param Builder<Product> $products
     * @return Builder<Product> those of them whose name, code or number this is
     */
    public static function named(Builder $products, string $words): Builder
    {
        $words = trim($words);
        $like = '%' . addcslashes($words, '%_\\') . '%';

        return $words === '' ? $products : $products->where(static fn ($product) => $product->where('name', 'like', $like)->orWhere('code', 'like', $like)
            ->orWhereHas('translations', static fn ($name) => $name->where('key', 'name')->where('value', 'like', $like))
            ->when(ctype_digit($words), static fn ($named) => $named->orWhere('id', (int) $words)));
    }

    /** @return array{id: int, name: string, code: string, picture: string, stock: int, kinds: list<string>, market: string} */
    public static function told(Product $product): array
    {
        return [
            'id' => (int) $product->id,
            'name' => trim((string) $product->name) !== '' ? (string) $product->name : '#' . $product->id,
            'code' => (string) $product->code,
            'picture' => (string) getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product'),
            'stock' => (int) $product->current_stock,
            'kinds' => InventoryService::kindsOf(variation: $product->getRawOriginal('variation')),
            'market' => StorefrontChoice::isTold(country: $product->storefront_country) ? StorefrontChoice::nameOf(country: (string) $product->storefront_country) : '',
        ];
    }

    /** @return list<string> */
    private static function columns(): array
    {
        return ProductCountry::isTracked() ? [...self::COLUMNS, 'storefront_country'] : self::COLUMNS;
    }
}
