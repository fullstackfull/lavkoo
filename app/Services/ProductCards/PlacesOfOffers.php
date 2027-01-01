<?php

namespace App\Services\ProductCards;

use App\Models\Product;
use App\Models\ProductCard;
use App\Models\ProductCardOffer;
use App\Services\Catalogue\PriceAfterDiscount;
use App\Services\Markets\MarketIsNotInForce;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Works out the place of every offer of a card by the rule of the shop and writes it down, so a list asks for a number and not for a price, a delivery and a
 * rating of every offer. Stock and closed shops are left out of the number, because those a list asks at the moment it is drawn.
 */
final readonly class PlacesOfOffers
{
    private const AT_ONCE = 100;

    public function __construct(private OrderOfOffers $order)
    {
    }

    public function refreshAll(): int
    {
        $many = 0;
        ProductCard::query()->withoutGlobalScopes()->open()->select(['id', 'storefront_country'])->chunkById(self::AT_ONCE, function (Collection $cards) use (&$many): void {
            $many += $cards->count();
            $this->refresh(cards: $cards);
        });

        return $many;
    }

    public function refreshOf(int $cardId): void
    {
        $this->refresh(cards: ProductCard::query()->withoutGlobalScopes()->open()->whereKey($cardId)->get(['id', 'storefront_country']));
    }

    public function refreshAround(int $productId): void
    {
        $cardId = ProductCardOffer::query()->withoutGlobalScopes()->where('product_id', $productId)->value('product_card_id');
        if ($cardId !== null) {
            $this->refreshOf(cardId: (int) $cardId);
        }
    }

    /** @param Collection<int, ProductCard> $cards */
    private function refresh(Collection $cards): void
    {
        if ($cards->isEmpty()) {
            return;
        }

        $offers = ProductCardOffer::query()->withoutGlobalScopes()->whereIn('product_card_id', $cards->modelKeys())->get();
        $products = Product::query()->withoutGlobalScopes()->whereIn('id', $offers->pluck('product_id'))->with(['clearanceSale' => static fn ($sale) => $sale->active()])->get()->keyBy('id');
        $ratings = $this->ratingsOf(sellerIds: $offers->pluck('seller_id')->unique()->all());

        foreach ($cards->groupBy('storefront_country') as $country => $ofTheCountry) {
            $this->inTheCountry(country: (string) $country, work: function () use ($ofTheCountry, $offers, $products, $ratings): void {
                foreach ($ofTheCountry as $card) {
                    $this->write(offers: $offers->where('product_card_id', $card->id), products: $products, ratings: $ratings);
                }
            });
        }
    }

    private function write(Collection $offers, Collection $products, array $ratings): void
    {
        foreach ($offers as $offer) {
            $product = $products->get($offer->product_id);
            if ($product !== null) {
                $offer->fill(['price' => PriceAfterDiscount::of($product), 'delivery' => DeliveryOfAProduct::costOf(product: $product), 'rating' => $ratings[$offer->seller_id] ?? 0]);
            }
        }
        foreach ($offers->sort($this->order->compare(...))->values() as $before => $offer) {
            $offer->place = $before + 1;
            if ($offer->isDirty()) {
                ProductCardOffer::query()->withoutGlobalScopes()->whereKey($offer->id)->update($offer->getDirty());
            }
        }
    }

    /** A country that was taken out of the shop keeps its places as they were: nobody reads them. */
    private function inTheCountry(string $country, callable $work): void
    {
        $storefronts = StorefrontResolver::fromConfig();
        if (!$storefronts->isEnabled()) {
            $work();

            return;
        }

        try {
            $context = $storefronts->contextOfRecordedCountry($country);
        } catch (MarketIsNotInForce) {
            return;
        }
        $context === null ? $work() : $context->serve(static fn () => $work());
    }

    /**
     * What customers give the goods of each seller, 0 standing for the shop itself.
     *
     * @param list<int> $sellerIds
     * @return array<int, float>
     */
    private function ratingsOf(array $sellerIds): array
    {
        $ofWhom = "CASE WHEN products.added_by = 'admin' THEN 0 ELSE products.user_id END";

        return DB::table('reviews')->join('products', 'products.id', '=', 'reviews.product_id')
            ->where('reviews.status', 1)->whereNull('reviews.delivery_man_id')
            ->whereIn(DB::raw($ofWhom), $sellerIds)
            ->groupBy(DB::raw($ofWhom))->selectRaw($ofWhom . ' as seller, avg(reviews.rating) as mean')
            ->pluck('mean', 'seller')->map(static fn (mixed $mean): float => round((float) $mean, 2))->all();
    }
}
