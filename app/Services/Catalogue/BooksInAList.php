<?php

namespace App\Services\Catalogue;

use App\Models\Author;
use App\Models\DigitalProductAuthor;
use App\Models\DigitalProductPublishingHouse;
use App\Models\PublishingHouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The digital products of the publishing houses or of the authors asked for. The number 0 stands for those that name none. */
final class BooksInAList
{
    private const NAMES_NONE = 0;

    /** @param array<int, int|string> $houses */
    public static function publishedBy(Builder $products, array $houses): Builder
    {
        return self::narrowed(products: $products, asked: $houses, links: DigitalProductPublishingHouse::class, key: 'publishing_house_id', named: PublishingHouse::class);
    }

    /** @param array<int, int|string> $authors */
    public static function writtenBy(Builder $products, array $authors): Builder
    {
        return self::narrowed(products: $products, asked: $authors, links: DigitalProductAuthor::class, key: 'author_id', named: Author::class);
    }

    /**
     * @param array<int, int|string> $asked
     * @param class-string<Model> $links
     * @param class-string<Model> $named
     */
    private static function narrowed(Builder $products, array $asked, string $links, string $key, string $named): Builder
    {
        $ids = array_map(intval(...), array_filter($asked, is_numeric(...)));
        $productsOf = static fn (Builder $names): Builder => $links::query()->select('product_id')->whereNotNull('product_id')->whereIn($key, $names->select('id'));

        return $products->where('product_type', 'digital')->where(static function (Builder $query) use ($ids, $productsOf, $named) {
            $query->whereIn('products.id', $productsOf($named::query()->whereIn('id', $ids)));
            if (in_array(self::NAMES_NONE, $ids, true)) {
                $query->orWhereNotIn('products.id', $productsOf($named::query()));
            }
        });
    }
}
