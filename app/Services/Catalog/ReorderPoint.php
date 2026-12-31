<?php

namespace App\Services\Catalog;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/** At how many pieces one product runs low. Empty, which it is until somebody types it, leaves the product to the number of its shop. */
final class ReorderPoint
{
    public const COLUMN = 'low_stock_at';

    public const RULE = 'sometimes|nullable|integer|min:0|max:1000000';

    private const READY = 'catalog.reorder_point_is_ready';

    /** Asked once, as long as the answer is yes. */
    public static function isReady(): bool
    {
        if (!app()->bound(self::READY) && Schema::hasColumn('products', self::COLUMN)) {
            app()->instance(self::READY, true);
        }

        return app()->bound(self::READY);
    }

    /** The product's own number, or what stands for its shop. */
    public static function of(?Product $product, int $otherwise): int
    {
        return $product?->getAttribute(self::COLUMN) ?? $otherwise;
    }

    /** The same as SQL. */
    public static function sql(string $otherwise): string
    {
        return self::isReady() ? 'COALESCE(products.' . self::COLUMN . ", {$otherwise})" : $otherwise;
    }

    /** The goods a list of low stock holds: below the number of the shop, or down to their own. */
    public static function lowOnly(Builder $products, int $belowTheShops): Builder
    {
        if (!self::isReady()) {
            return $products->where('current_stock', '<', $belowTheShops);
        }

        return $products->whereRaw('products.current_stock < COALESCE(products.' . self::COLUMN . ' + 1, ?)', [$belowTheShops]);
    }

    /** What a form says of it; a form that does not know it, as an older app, changes nothing. @return array<string, int|null> */
    public static function attributes(Request|array $form): array
    {
        $typed = $form instanceof Request ? $form->all() : $form;
        if (!array_key_exists(self::COLUMN, $typed) || !self::isReady()) {
            return [];
        }

        return [self::COLUMN => is_numeric($typed[self::COLUMN]) ? max(0, (int) $typed[self::COLUMN]) : null];
    }
}
