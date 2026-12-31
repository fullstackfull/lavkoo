<?php

namespace App\Services\Catalog;

use App\Events\ProductStockMoved;
use App\Models\Product;
use App\Models\RestockProduct;
use App\Models\RestockProductCustomer;
use App\Services\Marketplace\InventoryService;
use App\Services\ProductService;
use App\Support\AfterTheAnswer;
use Illuminate\Support\Collection;
use Throwable;

/** Who hears of a shelf that moved, whoever moved it: the house when its own goods run low, and the customers who wait when they are there again. */
final class ShelfNews
{
    public function __construct(private readonly LowShelves $lowShelves)
    {
    }

    public function heard(ProductStockMoved $moved): void
    {
        try {
            $product = Product::withoutGlobalScopes()->find($moved->productId);
            if ($product === null || $product->product_type !== 'physical') {
                return;
            }

            $this->lowShelves->look(product: $product);
            if ($moved->after > $moved->before) {
                $this->tellThoseWhoWait(product: $product);
            }
        } catch (Throwable $failure) {
            report($failure);    // the shelf has moved already and must not fail for its news
        }
    }

    /** A product nobody can open is not said to be there again: who asked is told when it is. */
    private function tellThoseWhoWait(Product $product): void
    {
        if ($product->status !== 1 || $product->request_status !== 1) {
            return;
        }

        $there = $this->askedForAndThere(product: $product);
        if ($there->isEmpty()) {
            return;
        }

        RestockProduct::whereIn('id', $there->pluck('id'))->delete();
        RestockProductCustomer::whereIn('restock_product_id', $there->pluck('id'))->delete();
        AfterTheAnswer::run(static function () use ($there): void {
            foreach ($there as $asked) {
                app(ProductService::class)->sendRestockProductNotification(restockRequest: $asked, type: 'restocked');
            }
        });
    }

    /** @return Collection<int, RestockProduct> */
    private function askedForAndThere(Product $product): Collection
    {
        $asked = RestockProduct::with('product')->where('product_id', $product->id)->get();
        if ($asked->isEmpty()) {
            return $asked;
        }

        $variations = array_filter((array) json_decode((string) $product->variation, true), is_array(...));
        $left = InventoryService::kindsOf(variation: $variations) === [] ? null : array_column($variations, 'qty', 'type');

        return $asked->filter(static fn (RestockProduct $request): bool => $left === null
            ? $product->current_stock > 0
            : (int) ($left[(string) $request->variant] ?? 0) > 0)->values();
    }
}
