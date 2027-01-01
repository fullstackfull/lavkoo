<?php

namespace App\Services\Wholesale;

use App\Enums\PagedList;
use App\Models\Product;
use App\Models\WholesaleGroup;
use App\Models\WholesalePrice;
use App\Services\Catalog\CostOfTheGoods;
use App\Services\Catalog\PriceInItsProductsMoney;
use App\Services\Marketplace\GoodsByNumber;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The prices somebody writes for a group. The administration writes them for the goods of the platform and a seller for their own, so each is given only those: `$sellerId`
 * is null for the administration.
 */
final readonly class WholesalePriceList
{
    public const MOST_PIECES = 100000;

    public function __construct(private CostOfTheGoods $costs, private SellerMarketScope $markets)
    {
    }

    /** @return Builder<Product> the products whose wholesale price is theirs to write */
    public function productsOf(?int $sellerId): Builder
    {
        $products = Product::query();

        return $sellerId === null
            ? $products->where('added_by', 'admin')
            : $this->markets->narrowQuery($products->ofSeller(sellerId: $sellerId));
    }

    /** @return Builder<WholesalePrice> */
    public function pricesOf(?int $sellerId, ?WholesaleGroup $group = null): Builder
    {
        $prices = WholesalePrice::query()->where('seller_id', $sellerId)->when($group !== null, static fn (Builder $prices) => $prices->where('group_id', $group->id));

        return $sellerId === null ? $prices : $this->markets->narrowByProduct(query: $prices, sellerId: $sellerId);
    }

    /** @return LengthAwarePaginator<int, Product> the products a group has a price for, each with its `wholesalePrices` in the order they are climbed down */
    public function page(WholesaleGroup $group, ?int $sellerId, string $words): LengthAwarePaginator
    {
        $products = GoodsByNumber::named(products: $this->productsOf(sellerId: $sellerId), words: $words)
            ->whereIn('id', $this->pricesOf(sellerId: $sellerId, group: $group)->select('product_id'))
            ->with(['digitalVariation', 'clearanceSale', 'translations'])->orderBy('name')->orderBy('id')
            ->paginate(PagedList::sizeOrTheShopsDefault())->withQueryString();

        $prices = $this->pricesOf(sellerId: $sellerId, group: $group)->whereIn('product_id', $products->pluck('id'))->orderBy('variant')->orderBy('from_quantity')->get()->groupBy('product_id');
        $products->each(static fn (Product $product) => $product->setRelation('wholesalePrices', $prices->get($product->id, collect())->each(static fn (WholesalePrice $price) => $price->setRelation('product', $product))));

        return $products;
    }

    /**
     * The prices of one product as steps to climb down: each with what everybody pays, and what is odd about it.
     *
     * @return list<array{id: int, variant: string, from: int, price: float, public: float, part: int, is_below_cost: bool, is_no_lower: bool}>
     */
    public function stairs(Product $product, ?int $sellerId): array
    {
        return $product->wholesalePrices->map(function (WholesalePrice $price) use ($product, $sellerId): array {
            $public = $this->publicPriceOf(product: $product, variant: $price->variant);

            return [
                'id' => $price->id,
                'variant' => $price->variant,
                'from' => $price->from_quantity,
                'price' => $price->price,
                'public' => $public,
                'part' => $public > 0 ? (int) max(4, min(100, round($price->price / $public * 100))) : 100,
                'is_below_cost' => $this->isBelowTheCost(price: $price, sellerId: $sellerId),
                'is_no_lower' => $price->price >= $public,
            ];
        })->all();
    }

    /** @param float $price as it is typed, in the money of the product */
    public function write(WholesaleGroup $group, Product $product, ?int $sellerId, ?string $variant, int $fromQuantity, float $price): WholesalePrice
    {
        $variant = trim((string) $variant);
        if (!WholesaleGroups::buysIn(group: $group, country: $product->{StorefrontCatalog::COLUMN})) {
            throw WholesaleRefusedException::because('this_group_buys_in_another_country');
        }
        if ($variant !== '' && !in_array($variant, $this->kindsOf(product: $product), true)) {
            throw WholesaleRefusedException::because('the_product_has_no_such_kind');
        }
        if ($price <= 0) {
            throw WholesaleRefusedException::because('a_price_is_more_than_nothing');
        }
        if ($fromQuantity < 1 || $fromQuantity > self::MOST_PIECES) {
            throw WholesaleRefusedException::because('the_number_of_pieces_is_not_right');
        }

        return WholesalePrice::query()->updateOrCreate(
            ['group_id' => $group->id, 'product_id' => $product->id, 'variant' => $variant, 'from_quantity' => $fromQuantity],
            ['seller_id' => $sellerId, 'price' => PriceInItsProductsMoney::stored(product: $product, typed: $price)],
        );
    }

    /** @return list<string> the names the basket knows the kinds of a product by */
    public function kindsOf(Product $product): array
    {
        return array_values(array_unique(array_filter([
            ...array_column(json_decode((string) $product->getRawOriginal('variation'), true) ?: [], 'type'),
            ...$product->digitalVariation->pluck('variant_key')->all(),
        ])));
    }

    /** Whether the goods cost more than the group pays, told only to whoever may read what they cost: the seller of the goods, and an employee who works with the costs. */
    public function isBelowTheCost(WholesalePrice $price, ?int $sellerId): bool
    {
        $product = $price->product;
        $cost = $product === null ? 0.0 : $this->costOf(product: $product, variant: $price->variant);

        return $cost > 0 && $price->price < $cost && ($sellerId !== null || $this->costs->mayBeSeen(country: $product->{StorefrontCatalog::COLUMN}));
    }

    /** Whether a price of the group changes nothing, because everybody pays as little already. */
    public function isNoLowerThanForEverybody(WholesalePrice $price): bool
    {
        return $price->product !== null && $price->price >= $this->publicPriceOf(product: $price->product, variant: $price->variant);
    }

    /** What everybody pays for one, as prices are stored. */
    public function publicPriceOf(Product $product, string $variant = ''): float
    {
        $listPrice = (float) (collect(json_decode((string) $product->getRawOriginal('variation'), true) ?: [])->firstWhere('type', $variant)['price']
            ?? $product->digitalVariation->firstWhere('variant_key', $variant)?->price
            ?? $product->unit_price);

        return $listPrice - (float) getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $listPrice, isPublic: true);
    }

    /** What one of the goods cost: of the kind the price is for, or else of the product. */
    private function costOf(Product $product, string $variant): float
    {
        $kind = collect(json_decode((string) $product->getRawOriginal('variation'), true) ?: [])->firstWhere('type', $variant);

        return (float) ($kind['purchase_price'] ?? 0) ?: (float) $product->purchase_price;
    }
}
