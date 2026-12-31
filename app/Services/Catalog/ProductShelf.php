<?php

namespace App\Services\Catalog;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

/**
 * How the goods of a list stand: enough of them, running low, sold out, or hidden from the customers. A hidden product is only hidden, whatever is
 * left of it, so every product is counted once; what is sent as a file has no stock and is in none of the first three. How little is "low" is the
 * product's own number where it has one ({@see ReorderPoint}), then the shop's own limit, then the platform's, as on the dashboard.
 */
final class ProductShelf
{
    public const PLENTY = 'plenty';

    public const LOW = 'low';

    public const SOLD_OUT = 'sold_out';

    public const HIDDEN = 'hidden';

    public const ALL = [self::PLENTY, self::LOW, self::SOLD_OUT, self::HIDDEN];

    private const LIMIT_OF_THE_SHOP = "CASE WHEN products.added_by = 'seller' THEN COALESCE((SELECT sellers.stock_limit FROM sellers WHERE sellers.id = products.user_id AND sellers.stock_limit >= 1), ?) ELSE ? END";

    /** What was asked for in an address, or null when it is none of the four. */
    public static function asked(mixed $state): ?string
    {
        return in_array($state, self::ALL, true) ? $state : null;
    }

    /** The number of pieces from which on a product is running low; for a product that is only being made, the limit of the platform. */
    public static function limitOf(?Product $product): int
    {
        return ReorderPoint::of(product: $product, otherwise: self::limitOfTheShop(shopsOwn: $product?->added_by === 'seller' ? $product->seller?->stock_limit : null));
    }

    /** The limit a shop has set for itself, or that of the platform where it has set none. */
    public static function limitOfTheShop(int|string|null $shopsOwn): int
    {
        return (int) $shopsOwn >= 1 ? (int) $shopsOwn : self::limitOfThePlatform();
    }

    /**
     * How a bottle stands for what is left: its state, and how full it is drawn. A full bottle is five times the limit, and the limit itself stands at
     * its lowest third, so that "little" looks little whatever the shop calls it.
     *
     * @return array{0: 'gone'|'low'|'full', 1: float}
     */
    public static function bottleOf(int $left, int $limit): array
    {
        return match (true) {
            $left <= 0 => ['gone', 0.0],
            $left <= $limit => ['low', round(.08 + .22 * $left / $limit, 2)],
            default => ['full', min(1.0, round(.3 + .7 * ($left - $limit) / ($limit * 4), 2))],
        };
    }

    public static function narrow(Builder $products, string $state): Builder
    {
        if ($state === self::HIDDEN) {
            return $products->where('products.status', 0);
        }

        $products->where('products.status', 1)->where('products.product_type', 'physical');
        $limit = self::limitOfThePlatform();

        return match ($state) {
            self::SOLD_OUT => $products->where('products.current_stock', '<=', 0),
            self::LOW => $products->where('products.current_stock', '>', 0)->whereRaw('products.current_stock <= ' . self::limit(), [$limit, $limit]),
            self::PLENTY => $products->whereRaw('products.current_stock > ' . self::limit(), [$limit, $limit]),
        };
    }

    /** @return array{plenty: int, low: int, sold_out: int, hidden: int} */
    public static function count(Builder $products): array
    {
        $limit = self::limitOfThePlatform();
        $stands = "products.status = 1 AND products.product_type = 'physical'";
        $row = $products->clone()->toBase()->selectRaw(
            "SUM(CASE WHEN {$stands} AND products.current_stock > 0 AND products.current_stock > " . self::limit() . ' THEN 1 ELSE 0 END) AS plenty, '
            . "SUM(CASE WHEN {$stands} AND products.current_stock > 0 AND products.current_stock <= " . self::limit() . ' THEN 1 ELSE 0 END) AS low, '
            . "SUM(CASE WHEN {$stands} AND products.current_stock <= 0 THEN 1 ELSE 0 END) AS sold_out, "
            . 'SUM(CASE WHEN products.status = 0 THEN 1 ELSE 0 END) AS hidden',
            [$limit, $limit, $limit, $limit],
        )->first();

        return array_map(intval(...), array_combine(self::ALL, [$row->plenty, $row->low, $row->sold_out, $row->hidden]));
    }

    /** What is low and what is gone, of the goods a customer can see. */
    public static function lowOrGone(Builder $products): Builder
    {
        $limit = self::limitOfThePlatform();

        return $products->where('products.status', 1)->where('products.product_type', 'physical')->whereRaw('products.current_stock <= ' . self::limit(), [$limit, $limit]);
    }

    private static function limit(): string
    {
        return ReorderPoint::sql(otherwise: self::LIMIT_OF_THE_SHOP);
    }

    private static function limitOfThePlatform(): int
    {
        return max(1, (int) getWebConfig(name: 'stock_limit'));
    }
}
