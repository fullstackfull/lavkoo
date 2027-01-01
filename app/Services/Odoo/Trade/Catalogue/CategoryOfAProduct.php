<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Models\Category;

/** The columns a product keeps its category in: the three levels, and the list of them. */
final class CategoryOfAProduct
{
    private const LEVELS = ['category_id', 'sub_category_id', 'sub_sub_category_id'];

    /** @return array<string, int|string> */
    public static function columns(Category $category): array
    {
        $chain = [];
        for ($step = $category; $step !== null && !in_array($step->id, $chain, true); $step = (int) $step->parent_id > 0 ? Category::withoutGlobalScopes()->find($step->parent_id) : null) {
            array_unshift($chain, $step->id);
        }
        $chain = array_slice($chain, 0, count(self::LEVELS));
        $columns = ['category_ids' => json_encode(array_map(static fn (int $id, int $level): array => ['id' => (string) $id, 'position' => $level + 1], $chain, array_keys($chain)))];
        foreach (self::LEVELS as $level => $column) {
            $columns[$column] = $chain[$level] ?? 0;
        }

        return $columns;
    }
}
