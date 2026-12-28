<?php

namespace App\Services\Catalog;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Whether a customer can buy what a shop keeps, and if not, why. What is for sale stands in the window (what runs low stands there too); everything else is
 * behind it for one reason only: the platform has not answered yet, sent it back, there is none left, or the shop took it out itself.
 */
final class ShopWindow
{
    public const FOR_SALE = 'for_sale';

    public const LOW = ProductShelf::LOW;

    public const SOLD_OUT = ProductShelf::SOLD_OUT;

    public const HIDDEN = ProductShelf::HIDDEN;

    public const WAITING = 'waiting';

    public const SENT_BACK = 'sent_back';

    /** What the list can be narrowed to on its own page; those that wait and those that came back have a page each. */
    private const ASKED_HERE = [self::FOR_SALE, self::LOW, self::SOLD_OUT, self::HIDDEN];

    private const NEW = 0;

    private const APPROVED = 1;

    private const DENIED = 2;

    /** As many as can be seen at one look through the glass. */
    private const IN_FRONT = 5;

    public static function asked(mixed $state): ?string
    {
        return in_array($state, self::ASKED_HERE, true) ? $state : null;
    }

    public static function narrow(Builder $products, string $state): Builder
    {
        $products->where('products.request_status', self::APPROVED);

        return $state === self::FOR_SALE ? self::thatCanBeBought(products: $products) : ProductShelf::narrow(products: $products, state: $state);
    }

    /** Why this one is or is not in the window. */
    public static function stateOf(Product $product): string
    {
        $left = (int) $product->current_stock;

        return match (true) {
            (int) $product->request_status === self::NEW => self::WAITING,
            (int) $product->request_status === self::DENIED => self::SENT_BACK,
            (int) $product->status !== 1 => self::HIDDEN,
            $product->product_type !== 'physical' => self::FOR_SALE,
            $left <= 0 => self::SOLD_OUT,
            $left <= ProductShelf::limitOf(product: $product) => self::LOW,
            default => self::FOR_SALE,
        };
    }

    /** @return array{for_sale: int, low: int, sold_out: int, hidden: int, waiting: int, sent_back: int, goods: Collection<int, Product>} */
    public static function of(int $sellerId): array
    {
        $goods = Product::query()->where('added_by', 'seller')->where('user_id', $sellerId);
        $answers = $goods->clone()->toBase()->selectRaw('request_status, COUNT(*) AS many')->groupBy('request_status')->pluck('many', 'request_status');
        $approved = $goods->where('products.request_status', self::APPROVED);
        $stock = ProductShelf::count(products: $approved);
        $forSale = self::thatCanBeBought(products: $approved);

        return [
            self::FOR_SALE => $forSale->count(),
            self::LOW => $stock[self::LOW],
            self::SOLD_OUT => $stock[self::SOLD_OUT],
            self::HIDDEN => $stock[self::HIDDEN],
            self::WAITING => (int) ($answers[self::NEW] ?? 0),
            self::SENT_BACK => (int) ($answers[self::DENIED] ?? 0),
            'goods' => $forSale->latest('id')->limit(self::IN_FRONT)->get(),
        ];
    }

    private static function thatCanBeBought(Builder $products): Builder
    {
        return $products->where('products.status', 1)
            ->where(static fn (Builder $one): Builder => $one->where('products.product_type', '!=', 'physical')->orWhere('products.current_stock', '>', 0));
    }
}
