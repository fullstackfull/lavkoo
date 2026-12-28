<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\Review;
use App\Models\Shop;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** How many published reviews the goods of a shop have and what they give it, asked once for all the shops of a list. */
class ReviewsOfShops
{
    /** The platform's own goods are kept under this number, which is also how the filter of the reviews calls them. */
    private const THE_PLATFORM = 0;

    /**
     * @param  Collection<int, Shop>  $shops
     * @return Collection<int, Shop> the same shops, each with `review_count` and `average_rating`
     */
    public static function writtenOn(Collection $shops): Collection
    {
        $published = Review::query()->whereNull('delivery_man_id')->where('status', 1)->select(['product_id', 'rating']);
        $goods = Product::query()->select(['id'])->selectRaw("CASE WHEN added_by = 'admin' THEN ? ELSE user_id END AS shop", [self::THE_PLATFORM]);
        $given = DB::query()
            ->fromSub($published->toBase(), 'published')
            ->joinSub($goods->toBase(), 'goods', static fn (JoinClause $join): JoinClause => $join->on('goods.id', '=', 'published.product_id'))
            ->groupBy('goods.shop')
            ->selectRaw('goods.shop, COUNT(*) AS many, AVG(published.rating) AS mean')
            ->get()->keyBy('shop');

        return $shops->each(static function (Shop $shop) use ($given): void {
            $said = $given->get($shop->author_type === 'admin' ? self::THE_PLATFORM : $shop->seller_id);
            $shop->review_count = (int) ($said->many ?? 0);
            $shop->average_rating = (float) ($said->mean ?? 0);
        });
    }
}
