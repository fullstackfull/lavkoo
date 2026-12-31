<?php

namespace App\Services\Marketplace;

use App\Models\Category;
use App\Models\Product;

/** The categories a product stands in, from the deepest upwards: what is said about a category holds for everything beneath it, and the nearest one has the say. */
final class CategoriesUpwards
{
    private const LEVELS = ['sub_sub_category_id', 'sub_category_id', 'category_id'];

    private const MOST = 10;

    /** @param mixed $product a product, or the copy of one an order keeps, as a row, a list or its text */
    public static function deepestOf(mixed $product): ?int
    {
        $product = is_string($product) ? json_decode($product, true) : $product;
        if (!is_array($product) && !$product instanceof \ArrayAccess) {
            return null;
        }
        foreach (self::LEVELS as $level) {
            if ((int) ($product[$level] ?? 0) > 0) {
                return (int) $product[$level];
            }
        }

        return null;
    }

    /** The deepest category a line was sold under, from its own copy of the product; from the product itself only where that copy does not say. */
    public static function deepestOfALine(mixed $copy, int|string|null $productId): ?int
    {
        return self::deepestOf(product: $copy) ?? self::deepestOf(product: Product::withoutGlobalScopes()->find($productId, ['id', ...self::LEVELS]));
    }

    /** @return list<int> this category and every one it lies in, the deepest first */
    public static function from(int|string|null $categoryId): array
    {
        $road = [];
        $id = (int) $categoryId;
        while ($id > 0 && !in_array($id, $road, true) && count($road) < self::MOST) {
            $road[] = $id;
            $id = (int) Category::withoutGlobalScopes()->whereKey($id)->value('parent_id');
        }

        return $road;
    }
}
