<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\RestockProduct;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The customers who asked to be told when a product of a shop is there again. */
final class ThoseWhoWait
{
    /**
     * @param Collection<int, Product> $products
     *
     * @return array<int, int> how many wait for each of these products, by its id; one that nobody waits for is not in it
     */
    public static function forEachOf(Collection $products): array
    {
        return RestockProduct::query()
            ->whereIn('product_id', $products->pluck('id'))
            ->withCount('restockProductCustomers')
            ->get(['id', 'product_id'])
            ->groupBy('product_id')
            ->map(static fn (Collection $asked): int => (int) $asked->sum('restock_product_customers_count'))
            ->filter()
            ->all();
    }

    /** How many products of the shop were asked for again; a product asked for in two kinds counts twice, as its list shows it. */
    public static function inTheShop(int $sellerId): int
    {
        return RestockProduct::query()->whereHas('product', static fn (Builder $product): Builder => $product->where(['added_by' => 'seller', 'user_id' => $sellerId]))->count();
    }
}
