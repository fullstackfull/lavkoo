<?php

namespace App\Services\Catalogue;

use App\Exceptions\PageOfTheShopIsMissing;
use App\Exceptions\ProductIsGoneForGood;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * What is offered to whoever comes to a page of the shop that is not there: the products of the department a deleted product stood in, or those whose
 * address begins as the missing one does, and the newest of the shop where neither has any. An address that was never one of the shop's asks nothing of
 * the database, because those are what a scanner sends by the thousand, and a shop whose database does not answer offers nothing.
 */
final class ProductsBesideAMissingPage
{
    private const OFFERED = 4;

    /** A first word shorter than this is "a" or "of", which half the shop begins with. */
    private const SHORTEST_WORD = 3;

    /** @return Collection<int, Product> */
    public static function after(?Throwable $missing): Collection
    {
        return rescue(static fn (): Collection => match (true) {
            $missing instanceof ProductIsGoneForGood => self::newest(static fn (Builder $products): Builder => $products->where('category_id', $missing->categoryId)),
            $missing instanceof PageOfTheShopIsMissing => self::newest(static fn (Builder $products): Builder => $products->where('slug', 'like', self::firstWordOf($missing->word) . '%')),
            default => collect(),
        }, collect(), report: false);
    }

    /**
     * @param callable(Builder<Product>): Builder<Product> $near
     *
     * @return Collection<int, Product>
     */
    private static function newest(callable $near): Collection
    {
        $products = static fn (): Builder => Product::query()->active()->latest('id')->limit(self::OFFERED);
        $found = $near($products())->get();

        return $found->isEmpty() ? $products()->get() : $found;
    }

    private static function firstWordOf(string $slug): string
    {
        return collect(explode('-', Str::slug($slug)))->first(static fn (string $word): bool => mb_strlen($word) >= self::SHORTEST_WORD, '');
    }
}
