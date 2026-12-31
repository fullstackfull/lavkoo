<?php

namespace App\Services\Marketplace;

use App\Models\Category;
use App\Models\Product;
use App\Services\Money\MoneyRules;

/**
 * The categories whose commission rules a product answers to.
 *
 * As shipped that is its main category alone, and a rule of a category beneath one rests. Where the owner switched {@see MoneyRules::A_CATEGORY_RULE_REACHES_BENEATH}
 * on, they are all the categories it stands in, from the deepest upwards, and the nearest that has a rule has the say.
 */
final class CategoriesUpwards
{
    private const MAIN = 'category_id';

    private const LEVELS = ['sub_sub_category_id', 'sub_category_id', self::MAIN];

    private const MOST = 10;

    public static function areAsked(): bool
    {
        return MoneyRules::isOn(rule: MoneyRules::A_CATEGORY_RULE_REACHES_BENEATH);
    }

    /**
     * The category a line names for its commission: the main one, or the deepest where the rules reach beneath.
     *
     * @param mixed $product a product, or the copy of one an order keeps, as a row, a list or its text
     */
    public static function ofAProduct(mixed $product): ?int
    {
        $product = is_string($product) ? json_decode($product, true) : $product;
        if (!is_array($product) && !$product instanceof \ArrayAccess) {
            return null;
        }
        if (!self::areAsked()) {
            return isset($product[self::MAIN]) ? (int) $product[self::MAIN] : null;
        }
        foreach (self::LEVELS as $level) {
            if ((int) ($product[$level] ?? 0) > 0) {
                return (int) $product[$level];
            }
        }

        return null;
    }

    /** The category a line was sold under, from its own copy of the product; from the product itself only where that copy does not say. */
    public static function ofALine(mixed $copy, int|string|null $productId): ?int
    {
        return self::ofAProduct(product: $copy) ?? self::ofAProduct(product: Product::withoutGlobalScopes()->find($productId, ['id', ...self::LEVELS]));
    }

    /** The category a product standing in this one would name: itself, or the main one above it where the rules do not reach beneath. */
    public static function ofAProductIn(int|string $categoryId): int
    {
        $road = self::areAsked() ? [] : self::road(categoryId: $categoryId);

        return $road === [] ? (int) $categoryId : end($road);
    }

    /** @return list<int> the categories whose rules a line that names this one answers to, the nearest first */
    public static function from(int|string|null $categoryId): array
    {
        return self::areAsked() ? self::road(categoryId: $categoryId) : array_values(array_filter([(int) $categoryId]));
    }

    /** @return list<int> this category and every one it lies in, the deepest first */
    private static function road(int|string|null $categoryId): array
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
