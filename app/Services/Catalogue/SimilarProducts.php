<?php

namespace App\Services\Catalogue;

use App\Models\Product;
use App\Services\ProductCards\OffersInLists;
use Illuminate\Database\Eloquent\Builder;

/**
 * The products beside a product, for the website and the app alike: of the same department, the nearest first. What can be bought stands before what is sold out,
 * then the same sub-department, the same brand and the nearest price.
 */
final class SimilarProducts
{
    /** Asks for them in their order; what a card reads of them is the asker's to add. */
    public static function of(Product $product): Builder
    {
        return self::inTheirOrder(
            products: self::otherCards(products: Product::active()->where('products.category_id', $product->category_id)->where('products.id', '!=', $product->id), beside: $product),
            beside: $product,
        );
    }

    private static function otherCards(Builder $products, Product $beside): Builder
    {
        $lists = app(OffersInLists::class);

        return $lists->once(products: $lists->withoutTheCardOf(products: $products, product: $beside));
    }

    private static function inTheirOrder(Builder $products, Product $beside): Builder
    {
        $products->orderByRaw("CASE WHEN products.product_type = 'digital' OR products.current_stock > 0 THEN 0 ELSE 1 END");
        foreach (['sub_sub_category_id', 'sub_category_id', 'brand_id'] as $kinship) {
            if ($beside->{$kinship}) {
                $products->orderByRaw("CASE WHEN products.$kinship = ? THEN 0 ELSE 1 END", [$beside->{$kinship}]);
            }
        }

        return PriceAfterDiscount::sortByNearness(products: $products, to: PriceAfterDiscount::of($beside))->orderByDesc('products.id');
    }
}
