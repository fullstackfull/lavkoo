<?php

namespace App\Services\Marketplace;

use App\Models\Product;
use App\Models\Review;
use Illuminate\Database\Eloquent\Builder;

/** What customers say of the goods of a shop, counted by the database: a page that shows two numbers of every shop reads no review for them. */
final class ReviewsOfShops
{
    public const NONE = ['count' => 0, 'sum' => 0, 'positive' => 0];

    private const POSITIVE_FROM = 4;

    /**
     * @param iterable<int|string|null> $sellerIds
     * @return array<int, array{count: int, sum: int, positive: int}> of the shops that have any
     */
    public static function of(iterable $sellerIds): array
    {
        $ids = collect($sellerIds)->filter()->map(intval(...))->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        $goods = Product::query()->withoutGlobalScope('translate')->where('added_by', 'seller')->whereIn('user_id', $ids)->select(['products.id', 'products.user_id']);

        return Review::query()->withoutGlobalScopes()->joinSub($goods, 'goods', 'goods.id', '=', 'reviews.product_id')->where('reviews.status', 1)
            ->groupBy('goods.user_id')
            ->selectRaw('goods.user_id as seller, count(*) as said, coalesce(sum(reviews.rating), 0) as total, coalesce(sum(case when reviews.rating >= ? then 1 else 0 end), 0) as good', [self::POSITIVE_FROM])
            ->toBase()->get()
            ->mapWithKeys(static fn (object $row): array => [(int) $row->seller => ['count' => (int) $row->said, 'sum' => (int) $row->total, 'positive' => (int) $row->good]])->all();
    }

    /** @return array{products: int, reviews: int} how many goods the seller of this product has on sale, the platform being one of them, and how often they were reviewed */
    public static function besideAProduct(Product $product): array
    {
        $goods = Product::active()->withoutGlobalScope('translate')
            ->where('added_by', $product->added_by === 'seller' ? 'seller' : 'admin')
            ->when($product->added_by === 'seller', static fn (Builder $own) => $own->where('user_id', $product->user_id));

        return ['products' => (clone $goods)->count(), 'reviews' => Review::active()->whereIn('product_id', $goods->select('products.id'))->count()];
    }
}
