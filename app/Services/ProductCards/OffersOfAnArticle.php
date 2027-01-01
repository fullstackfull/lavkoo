<?php

namespace App\Services\ProductCards;

use App\Models\Product;
use App\Models\ProductCard;
use App\Models\ProductCardOffer;
use App\Models\ProductSeo;
use App\Services\Marketplace\ReviewsOfShops;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Rows;
use Illuminate\Support\Facades\Schema;

/** The offers of the card a product stands on, as its page and the app show them beside each other. Of a product that stands alone there is nothing to tell. */
final readonly class OffersOfAnArticle
{
    public function __construct(private ProductCards $cards, private CardsAtAGlance $glance, private OrderOfOffers $order)
    {
    }

    /**
     * @return array{id: int, name: string, sellers: int, rating: float, reviews: int, order: list<string>, offers: list<array<string, mixed>>}|null
     */
    public function around(Product $product): ?array
    {
        $offers = $this->onSale(productId: $product->id);
        if ($offers->count() < 2 || !$offers->contains('product_id', $product->id)) {
            return null;
        }

        $card = ProductCard::query()->withoutGlobalScopes()->findOrFail($offers->first()->product_card_id);
        $ratings = ReviewsOfShops::of(sellerIds: $offers->pluck('seller_id'));
        $own = $offers->firstWhere('product_id', $product->id);
        $this->glance->expect(productIds: [$product->id]);
        $said = $this->glance->of(productId: $product->id);

        return [
            'id' => $card->id,
            'name' => $card->name,
            'sellers' => $offers->count(),
            'rating' => $said['rating'] ?? 0.0,
            'reviews' => $said['reviews'] ?? 0,
            'order' => $this->order->rule(),
            'offers' => $offers->values()->map(fn (ProductCardOffer $offer, int $before): array => $this->told(
                offer: $offer, isFirst: $before === 0, own: $own, said: $ratings[$offer->seller_id] ?? ReviewsOfShops::NONE,
            ))->all(),
        ];
    }

    /** The offer a customer is led to from the address of one that is not on sale any more. */
    public function firstInsteadOf(string $slug): ?Product
    {
        if (!$this->cards->areOn()) {
            return null;
        }

        $gone = Product::query()->withoutGlobalScope('translate')->where('slug', $slug)->value('id');

        return $gone === null ? null : $this->onSale(productId: (int) $gone)->first()?->product;
    }

    /** The one address search engines are told of: the oldest offer on sale, because the first one changes with every price. */
    public function addressForSearch(Product $product): Product
    {
        $offers = $this->onSale(productId: $product->id);
        if ($offers->count() < 2) {
            return $product;
        }

        $kept = $this->keptFromSearch(productIds: $offers->pluck('product_id')->all());

        return ($offers->sortBy('product_id')->first(static fn (ProductCardOffer $offer): bool => !$kept->has($offer->product_id)))?->product ?? $product;
    }

    /**
     * Of the products a map for search engines would name, those that point to another offer of their card.
     *
     * @param Rows<int, int> $productIds
     * @return Rows<int, int> by product
     */
    public function pointingElsewhere(Rows $productIds): Rows
    {
        if (!$this->cards->areOn()) {
            return new Rows();
        }

        return ProductCardOffer::query()->toBase()->orderBy('product_id')->get(['product_id', 'product_card_id'])
            ->whereIn('product_id', $productIds)->groupBy('product_card_id')
            ->flatMap(static fn (Rows $offers): Rows => $offers->slice(1)->pluck('product_id'))->flip();
    }

    /** @return Rows<int, int> by product */
    private function keptFromSearch(array $productIds): Rows
    {
        return Schema::hasTable('product_seos') ? ProductSeo::query()->hiddenByAChoice()->whereIn('product_id', $productIds)->pluck('product_id')->flip() : new Rows();
    }

    /** @return Collection<int, ProductCardOffer> the first of them first */
    private function onSale(int $productId): Collection
    {
        if (!$this->cards->areOn()) {
            return new Collection();
        }

        $offers = ProductCardOffer::query()->whereIn('product_card_id', ProductCardOffer::query()->select('product_card_id')->where('product_id', $productId))->get();
        if ($offers->isEmpty()) {
            return $offers;
        }

        $products = Product::active()->whereIn('products.id', $offers->pluck('product_id'))
            ->with(['seller.shop', 'clearanceSale' => static fn ($sale) => $sale->active()])
            ->select('products.*')->selectRaw(OffersInLists::canBeBought(products: 'products') . ' as can_be_bought')->get()->keyBy('id');

        return $offers->filter(static fn (ProductCardOffer $offer): bool => $products->has($offer->product_id))
            ->each(static fn (ProductCardOffer $offer) => $offer->setRelation('product', $products[$offer->product_id]))
            ->sortBy(static fn (ProductCardOffer $offer): array => [-(int) $offer->product->can_be_bought, $offer->place, $offer->product_id])->values();
    }

    /** @return array<string, mixed> money in the shop's own currency, as every price of the app is */
    private function told(ProductCardOffer $offer, bool $isFirst, ProductCardOffer $own, array $said): array
    {
        $product = $offer->product;
        $price = (float) getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'value');
        $isTheShops = $offer->seller_id === ProductCardOffer::THE_SHOP_ITSELF;
        $shop = $isTheShops ? null : $product->seller?->shop;

        return [
            'product_id' => $product->id,
            'slug' => $product->slug,
            'is_this' => $offer->product_id === $own->product_id,
            'is_first' => $isFirst,
            'seller' => [
                'id' => $offer->seller_id,
                'name' => (string) ($isTheShops ? getInHouseShopConfig(key: 'name') : $shop?->name),
                'shop_slug' => $isTheShops ? getInHouseShopConfig(key: 'slug') : $shop?->slug,
                'rating' => $isTheShops ? round($offer->rating, 1) : ($said['count'] > 0 ? round($said['sum'] / $said['count'], 1) : 0.0),
                'reviews' => $isTheShops ? null : $said['count'],
            ],
            'price' => $price,
            'price_before' => (float) $product->unit_price,
            'delivery' => $offer->delivery,
            'total' => $price + $offer->delivery,
            'can_be_bought' => (bool) $product->can_be_bought,
            'in_stock' => $product->product_type === 'digital' || $product->current_stock > 0,
            'variants' => $this->variants(offer: $offer, own: $own),
        ];
    }

    /** @return list<array{of_this: string, type: string, price: float, total: float, in_stock: bool}> what each variant of the product that is read costs here */
    private function variants(ProductCardOffer $offer, ProductCardOffer $own): array
    {
        $rows = collect(VariantsOfACard::rowsOf(product: $offer->product))->keyBy('type');
        $told = [];
        foreach ($own->variants ?? [] as $ofTheCard => $ofThis) {
            $row = $rows->get($offer->variants[$ofTheCard] ?? '');
            if ($row !== null) {
                $price = (float) getProductPriceByType(product: $offer->product, type: 'discounted_unit_price', result: 'value', price: $row['price']);
                $told[] = ['of_this' => (string) $ofThis, 'type' => $row['type'], 'price' => $price, 'total' => $price + $offer->delivery, 'in_stock' => $offer->product->product_type === 'digital' || $row['qty'] > 0];
            }
        }

        return $told;
    }
}
