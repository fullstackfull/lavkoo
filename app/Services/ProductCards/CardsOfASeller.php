<?php

namespace App\Services\ProductCards;

use App\Exceptions\CardCannotBeJoinedException;
use App\Models\Product;
use App\Models\ProductCardOffer;
use App\Models\ProductCardRequest;
use App\Services\AuditLogger;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Storefront\HomeCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * What a seller does about the cards: asks to stand on one with a product of theirs, reads where each offer stands and why, takes a request back, leaves.
 * Of the other sellers they read what every customer reads, and of the reason only its name.
 */
final readonly class CardsOfASeller
{
    public const FIRST = 'first';
    public const NOT_ON_SALE = 'not_on_sale';
    public const SOLD_OUT = 'sold_out';
    public const SHOP_CLOSED = 'shop_closed';
    public const REASONS = [self::FIRST, self::NOT_ON_SALE, self::SOLD_OUT, self::SHOP_CLOSED, OrderOfOffers::PRICE, OrderOfOffers::RATING, OrderOfOffers::AGE];

    private const MOST_FOUND = 20;

    public function __construct(private SellerMarketScope $markets, private OrderOfOffers $order, private JoiningOfOffers $joining, private AuditLogger $audit)
    {
    }

    /** @return Builder<ProductCardOffer> */
    public function offers(int $sellerId): Builder
    {
        return $this->markets->narrowByProduct(query: ProductCardOffer::query()->where('product_card_offers.seller_id', $sellerId), sellerId: $sellerId);
    }

    /** @return Builder<ProductCardRequest> what they asked for themselves, and what was decided about it */
    public function requests(int $sellerId): Builder
    {
        return $this->markets->narrowByProduct(query: ProductCardRequest::query()->where('seller_id', $sellerId), sellerId: $sellerId);
    }

    /** @return Builder<Product> */
    public function ownProducts(int $sellerId): Builder
    {
        return $this->markets->narrowQuery(Product::ofSeller(sellerId: $sellerId));
    }

    /** @return Builder<Product> those on sale that stand on no card yet */
    public function withoutACard(int $sellerId, string $words): Builder
    {
        $words = trim($words);

        return $this->ownProducts(sellerId: $sellerId)->where(['products.status' => 1, 'products.request_status' => 1])
            ->whereNotIn('products.id', ProductCardOffer::query()->select('product_id')->where('seller_id', $sellerId))
            ->when($words !== '', static fn (Builder $found): Builder => $found->where(static fn (Builder $either): Builder => $either
                ->where('products.name', 'like', '%' . addcslashes($words, '%_\\') . '%')->orWhere('products.barcode', $words)->orWhere('products.code', $words)));
    }

    /**
     * The articles of other sellers a product of theirs may be: by its barcode, or by words of the name.
     *
     * @return Collection<int, Product>
     */
    public function theSameElsewhere(Product $product, string $words): Collection
    {
        $words = trim($words);

        return $this->sameCountry(product: $product)
            ->where(static fn (Builder $found): Builder => $words === ''
                ? $found->whereNotNull('products.barcode')->where('products.barcode', '!=', '')->where('products.barcode', $product->barcode)
                : $found->where('products.barcode', $words)->orWhere('products.name', 'like', '%' . addcslashes($words, '%_\\') . '%'))
            ->with('brand')->orderBy('products.id')->limit(self::MOST_FOUND)->get();
    }

    public function ask(Product $product, int $withProductId, int $sellerId): ProductCardRequest
    {
        if (!$this->sameCountry(product: $product)->whereKey($withProductId)->exists()) {
            throw CardCannotBeJoinedException::because(words: translate('one_of_the_two_products_is_not_there_any_more'));
        }
        if (ProductCardOffer::query()->where('product_id', $product->id)->exists()) {
            throw CardCannotBeJoinedException::because(words: translate('your_product_stands_on_a_card_already_leave_it_first'));
        }

        try {
            return DB::transaction(function () use ($product, $sellerId, $withProductId): ProductCardRequest {
                $request = ProductCardRequest::query()->create([
                    'product_id' => $product->id, 'with_product_id' => $withProductId, 'seller_id' => $sellerId, 'status' => ProductCardRequest::WAITING,
                    'waits_as' => ProductCardRequest::pair($product->id, $withProductId),
                ]);
                $this->tell(action: 'product_card.asked', request: $request, sellerId: $sellerId, country: $product->storefront_country);

                return $request;
            });
        } catch (UniqueConstraintViolationException) {
            throw CardCannotBeJoinedException::because(words: translate('these_two_products_wait_for_a_decision_already'));
        }
    }

    public function withdraw(ProductCardRequest $request, int $sellerId): void
    {
        DB::transaction(function () use ($request, $sellerId): void {
            $isTaken = ProductCardRequest::query()->whereKey($request->id)->where(['status' => ProductCardRequest::WAITING, 'seller_id' => $sellerId])
                ->update(['status' => ProductCardRequest::WITHDRAWN, 'waits_as' => null, 'decided_at' => now()]);
            if ($isTaken === 0) {
                throw CardCannotBeJoinedException::because(words: translate('somebody_decided_about_this_already'));
            }
            $this->tell(action: 'product_card.withdrawn', request: $request, sellerId: $sellerId, country: $request->product?->storefront_country);
        });
    }

    public function leave(ProductCardOffer $offer): void
    {
        $this->joining->separate(offer: $offer);
    }

    /**
     * Where each of these offers stands and why. The rule and the numbers written beside the offers answer it; stock, shops and what is on sale are asked now.
     *
     * @param Collection<int, ProductCardOffer> $offers
     * @return array<int, array{sellers: int, place: int|null, why: string}> by the number of the offer
     */
    public function standingOf(Collection $offers): array
    {
        $all = ProductCardOffer::query()->withoutGlobalScopes()->whereIn('product_card_id', $offers->pluck('product_card_id'))->orderBy('place')->orderBy('product_id')->get();
        $onSale = $this->onSale(productIds: $all->pluck('product_id')->all());

        return $offers->mapWithKeys(function (ProductCardOffer $offer) use ($all, $onSale): array {
            $shown = $all->where('product_card_id', $offer->product_card_id)->filter(static fn (ProductCardOffer $other): bool => isset($onSale[$other->product_id]))
                ->sortBy(static fn (ProductCardOffer $other): array => [-$onSale[$other->product_id]->can_be_bought, $other->place, $other->product_id])->values();
            $place = $shown->search(static fn (ProductCardOffer $other): bool => $other->id === $offer->id);
            $own = $onSale[$offer->product_id] ?? null;

            return [$offer->id => [
                'sellers' => $shown->count(),
                'place' => $place === false ? null : $place + 1,
                'why' => match (true) {
                    $own === null => self::NOT_ON_SALE,
                    $place === 0 => self::FIRST,
                    $own->can_be_bought < $onSale[$shown->first()->product_id]->can_be_bought => $own->has_stock ? self::SHOP_CLOSED : self::SOLD_OUT,
                    default => $this->order->whatDecides(one: $shown->first(), other: $offer),
                },
            ]];
        })->all();
    }

    /** @return array<int, object{can_be_bought: int, has_stock: int}> */
    private function onSale(array $productIds): array
    {
        return Product::query()->withoutGlobalScopes()->whereIn('products.id', $productIds)->where(['products.status' => 1, 'products.request_status' => 1])->sellerApproved()
            ->select('products.id')->selectRaw(OffersInLists::canBeBought(products: 'products') . " as can_be_bought, (CASE WHEN products.product_type = 'digital' OR products.current_stock > 0 THEN 1 ELSE 0 END) as has_stock")
            ->toBase()->get()->keyBy('id')->all();
    }

    /** @return Builder<Product> what other sellers have on sale in the country of this product */
    private function sameCountry(Product $product): Builder
    {
        return Product::query()->withoutGlobalScope('translate')->where(['products.status' => 1, 'products.request_status' => 1])->sellerApproved()
            ->where('products.storefront_country', $product->storefront_country ?: HomeCountry::code())
            ->whereNot(static fn (Builder $own): Builder => $own->where(['products.added_by' => $product->added_by, 'products.user_id' => $product->user_id]));
    }

    private function tell(string $action, ProductCardRequest $request, int $sellerId, ?string $country): void
    {
        $this->audit->recordOrFail(action: $action, subject: $request, after: ['product' => $request->product_id, 'with' => $request->with_product_id], context: ['seller_id' => $sellerId], country: $country);
    }
}
