<?php

namespace App\Services\Catalogue;

use App\Models\Review;
use Illuminate\Database\Eloquent\Builder;

/**
 * The star band a customer asked to browse, when what the URL carried is a whole number of stars.
 *
 * `?ratings=` is read at exactly two places and posted by nothing: no storefront form, no theme partial, no API route and neither Flutter
 * app sends it. It is a GET parameter all the same, so any visitor can append it, and both readers were wrong in a different way.
 *
 * `ProductManager::getProductListData()` had
 *
 *     ->when($request['ratings'] != null, function ($query) use ($request) {
 *         return $query->whereHas('rating', function ($query) use ($request) {
 *             return $query;                       // the posted figure is never read
 *         });
 *     });
 *
 * -- a closure that filters nothing, so `?ratings=3` on any list screen quietly dropped every product with no review and kept a
 * one-star product beside a five-star one. `Web\ProductListController::getFlashDealsView()` had the other reader, a block that ran
 * AFTER `->paginate(20)` and ended in a 500 three separate ways: `$products->map()` on a paginator answers a Collection, and
 * `$product->rating->pluck('average')[0]` is `Undefined array key 0` for a product with no reviews; `Collection::paginate()` does not
 * exist, so a catalogue where every product HAD a review was a `BadMethodCallException`; and `$request['ratings'] + 1` on a word is
 * `TypeError: Unsupported operand types: string + int`. So `/flash-deals/{id}?ratings=anything` was a 500 for every visitor.
 *
 * What the dead block says the filter means is unambiguous -- `rating >= N` and `rating < N + 1`, N being the star -- and that is what
 * this applies, in the query, before anything is paginated. A value that is not a whole number of stars is no filter at all, which is
 * what both call sites already do with an absent one.
 */
final class RatingFilter
{
    private const LOWEST_STAR = 1;
    private const HIGHEST_STAR = 5;

    /** The star asked for, or null when the URL carried something that is not one of the five. */
    public static function starsAskedFor(mixed $value): ?int
    {
        if (!is_numeric($value) || (float) $value !== (float) (int) $value) {
            return null;
        }
        $stars = (int) $value;

        return $stars < self::LOWEST_STAR || $stars > self::HIGHEST_STAR ? null : $stars;
    }

    /**
     * The products whose average published review sits inside that star's band.
     *
     * Built from the model rather than the table so the review's own global scopes come with it: outside a panel a review counts only
     * once it is published (`status = 1`), which is the same set the `Product::rating()` relation averages for the stars a page shows.
     *
     * @return Builder<Review>
     */
    public static function productsRated(int $stars): Builder
    {
        return self::reviewsOfProducts()->groupBy('product_id')->havingRaw('avg(rating) >= ? and avg(rating) < ?', [$stars, $stars + 1]);
    }

    /** @return Builder<Review> */
    public static function productsRatedAtLeast(int $stars): Builder
    {
        return self::reviewsOfProducts()->groupBy('product_id')->havingRaw('avg(rating) >= ?', [$stars]);
    }

    /** @return Builder<Review> */
    private static function reviewsOfProducts(): Builder
    {
        return Review::query()->select('product_id')->whereNull('delivery_man_id');
    }
}
