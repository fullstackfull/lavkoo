<?php

namespace App\Services\Catalog\Sheets;

use App\Models\Brand;
use App\Models\Category;
use Modules\TaxModule\app\Models\Tax;

/** What the numbers in a sheet may name: the categories by their level, the brands and the taxes of the shop. Each is read once for a whole sheet. */
final class ShopsLists
{
    /** The level a category of each column stands on. */
    private const LEVELS = ['category_id' => 0, 'sub_category_id' => 1, 'sub_sub_category_id' => 2];

    /** @var array<int, int>|null */
    private ?array $levels = null;

    /** @var array<int, true>|null */
    private ?array $brands = null;

    /** @var array<int, true>|null */
    private ?array $taxes = null;

    public function hasCategory(string $column, int $id): bool
    {
        $this->levels ??= Category::withoutGlobalScopes()->pluck('position', 'id')->map(intval(...))->all();

        return ($this->levels[$id] ?? null) === self::LEVELS[$column];
    }

    public function hasBrand(int $id): bool
    {
        $this->brands ??= array_fill_keys(Brand::withoutGlobalScopes()->pluck('id')->all(), true);

        return isset($this->brands[$id]);
    }

    /** @param list<int> $ids */
    public function haveTaxes(array $ids): bool
    {
        $this->taxes ??= array_fill_keys(Tax::pluck('id')->all(), true);

        return array_diff_key(array_flip($ids), $this->taxes) === [];
    }
}
