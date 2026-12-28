<?php

namespace App\Services\Deals;

use App\Models\Product;
use App\Models\StockClearanceProduct;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The last pieces a customer can buy at this moment, each with what `ProductManager::getPriorityWiseClearanceSaleProductsQuery` lines it up by, so
 * that the page of the order shows the real line while the rules are chosen. They come in the order they were made, which decides between two alike.
 */
final class TheShelfOfTheLastPieces
{
    /** @return Collection<int, array{product: Product, is: array<string, mixed>}> */
    public static function pieces(): Collection
    {
        return Product::active()
            ->whereIn('id', StockClearanceProduct::active()->pluck('product_id'))
            ->with(['clearanceSale.setup', 'seller.shop'])
            ->withCount(['orderDetails', 'reviews'])
            ->withAvg('reviews', 'rating')
            ->orderBy('id')
            ->get()
            ->map(static fn (Product $product): array => ['product' => $product, 'is' => self::isLinedUpBy(product: $product)]);
    }

    /** @return array<string, mixed> */
    private static function isLinedUpBy(Product $product): array
    {
        $ends = $product->clearanceSale?->setup?->duration_end_date;

        return [
            'id' => (int) $product->id,
            'days' => (int) abs($product->created_at?->copy()->startOfDay()->diffInDays(Carbon::today()) ?? 0),
            'ends' => (int) $ends?->getTimestamp(),
            'left' => (int) max(0, Carbon::today()->diffInDays($ends?->copy()->startOfDay() ?? Carbon::today())),
            'isOver' => $ends !== null && $ends->isPast(),
            'orders' => (int) $product->order_details_count,
            'reviews' => (int) $product->reviews_count,
            'rating' => round(num: (float) $product->reviews_avg_rating, precision: 1),
            'name' => (string) $product->name,
            'soldOut' => $product->product_type !== 'digital' && $product->current_stock <= 0,
            'closed' => (bool) $product->is_shop_temporary_close,
            'shop' => (int) $product->clearanceSale?->shop_id,
        ];
    }
}
