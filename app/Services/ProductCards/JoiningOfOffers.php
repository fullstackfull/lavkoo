<?php

namespace App\Services\ProductCards;

use App\Exceptions\CardCannotBeJoinedException;
use App\Models\Product;
use App\Models\ProductCard;
use App\Models\ProductCardOffer;
use App\Models\ProductCardRequest;
use App\Services\AuditLogger;
use App\Services\Storefront\HomeCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Two products of two sellers come to stand on one card, and leave it. Neither product is written to: not its stock, its price, its address or its owner.
 * A person of the administration joins, and each joining, refusal and separation leaves a line in the trail that each of the sellers concerned reads.
 */
final readonly class JoiningOfOffers
{
    public function __construct(private PlacesOfOffers $places, private AuditLogger $audit)
    {
    }

    /** @param array<int|string, mixed>|null $variants what the person matched, by the place of the variant on the card */
    public function join(ProductCardRequest $request, int $adminId, ?array $variants = null): ProductCard
    {
        $card = DB::transaction(function () use ($adminId, $request, $variants): ProductCard {
            $request = $this->stillWaiting(request: $request);
            $products = $this->held(request: $request);
            $offers = ProductCardOffer::query()->withoutGlobalScopes()->whereIn('product_id', $products->modelKeys())->lockForUpdate()->get()->keyBy('product_id');
            $this->refuseWhatIsNotTheSame(products: $products, offers: $offers);

            $card = $offers->isEmpty()
                ? $this->newCard(face: $products[$request->with_product_id])
                : ProductCard::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($offers->first()->product_card_id);
            foreach ($products->sortBy(static fn (Product $product): int => $product->id === $request->with_product_id ? 0 : 1) as $product) {
                if (!$offers->has($product->id)) {
                    $this->add(card: $card, product: $product, adminId: $adminId, chosen: $product->id === $request->product_id ? $variants : null);
                }
            }
            $this->decide(request: $request, status: ProductCardRequest::JOINED, adminId: $adminId);
            $this->tell(action: 'product_card.joined', card: $card, before: null, after: ['products' => $this->numbersOn(card: $card)]);

            return $card;
        });
        $this->places->refreshOf(cardId: $card->id);
        cacheRemoveByType(type: 'products');

        return $card;
    }

    public function refuse(ProductCardRequest $request, int $adminId, string $reason): void
    {
        DB::transaction(function () use ($adminId, $reason, $request): void {
            $request = $this->stillWaiting(request: $request);
            $this->decide(request: $request, status: ProductCardRequest::REFUSED, adminId: $adminId, reason: $reason);
            $this->write(
                action: 'product_card.refused', subject: $request, before: ['status' => ProductCardRequest::WAITING], after: ['status' => ProductCardRequest::REFUSED, 'reason' => $reason],
                country: $request->product?->storefront_country, sellerId: $request->seller_id,
            );
        });
    }

    /** Takes one offer off its card. The product stands alone again, as it did before; a card on which one offer is left is closed and kept. */
    public function separate(ProductCardOffer $offer, ?int $adminId = null, string $reason = ''): void
    {
        $cardId = DB::transaction(function () use ($adminId, $offer, $reason): int {
            $card = ProductCard::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($offer->product_card_id);
            $before = $this->numbersOn(card: $card);
            if (!in_array($offer->product_id, $before, true)) {
                throw CardCannotBeJoinedException::because(words: translate('this_product_is_not_on_the_card_any_more'));
            }

            $left = array_values(array_diff($before, [$offer->product_id]));
            foreach ($left as $other) {
                ProductCardRequest::query()->create([
                    'product_id' => $offer->product_id, 'with_product_id' => $other, 'status' => ProductCardRequest::SEPARATED,
                    'reason' => $reason !== '' ? $reason : null, 'decided_by' => $adminId, 'decided_at' => now(),
                    'seller_id' => $adminId === null ? $offer->seller_id : null,
                ]);
            }
            $this->tell(action: 'product_card.separated', card: $card, before: ['products' => $before], after: ['products' => count($left) > 1 ? $left : [], 'taken_off' => $offer->product_id, 'reason' => $reason]);
            $this->takeOff(card: $card, productIds: count($left) > 1 ? [$offer->product_id] : $before);

            return $card->id;
        });
        $this->places->refreshOf(cardId: $cardId);
        cacheRemoveByType(type: 'products');
    }

    /** A product that is deleted leaves its card with it. */
    public function forget(int $productId): void
    {
        ProductCardRequest::query()->withoutGlobalScopes()->where(static fn (Builder $either): Builder => $either->where('product_id', $productId)->orWhere('with_product_id', $productId))->delete();
        $cardId = ProductCardOffer::query()->withoutGlobalScopes()->where('product_id', $productId)->value('product_card_id');
        $card = $cardId === null ? null : ProductCard::query()->withoutGlobalScopes()->find($cardId);
        if ($card !== null) {
            $left = array_values(array_diff($this->numbersOn(card: $card), [$productId]));
            $this->takeOff(card: $card, productIds: count($left) > 1 ? [$productId] : [$productId, ...$left]);
            $this->places->refreshOf(cardId: $card->id);
        }
    }

    /** @param list<int> $productIds */
    private function takeOff(ProductCard $card, array $productIds): void
    {
        ProductCardOffer::query()->withoutGlobalScopes()->where('product_card_id', $card->id)->whereIn('product_id', $productIds)->delete();
        $left = $this->numbersOn(card: $card);
        $card->update(match (true) {
            $left === [] => ['closed_at' => now()],
            in_array($card->pictured_by, $left, true) => [],
            default => ['pictured_by' => min($left)],
        });
    }

    private function stillWaiting(ProductCardRequest $request): ProductCardRequest
    {
        $request = ProductCardRequest::query()->lockForUpdate()->findOrFail($request->id);
        if ($request->status !== ProductCardRequest::WAITING) {
            throw CardCannotBeJoinedException::because(words: translate('somebody_decided_about_this_already'));
        }

        return $request;
    }

    /** @return Collection<int, Product> both products by their number, held until the end so that two people cannot join one of them to two cards */
    private function held(ProductCardRequest $request): Collection
    {
        $products = Product::query()->withoutGlobalScope('translate')->whereIn('id', [$request->product_id, $request->with_product_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($products->count() !== 2) {
            throw CardCannotBeJoinedException::because(words: translate('one_of_the_two_products_is_not_there_any_more'));
        }

        return $products;
    }

    private function refuseWhatIsNotTheSame(Collection $products, Collection $offers): void
    {
        [$one, $other] = $products->values()->all();
        $cards = $offers->pluck('product_card_id')->unique();
        $why = match (true) {
            $offers->count() === 2 && $cards->count() === 1 => translate('the_two_products_stand_on_one_card_already'),
            $offers->count() === 2 => translate('each_of_the_two_stands_on_a_card_of_its_own_separate_one_first'),
            $this->countryOf(product: $one) !== $this->countryOf(product: $other) => translate('the_two_products_are_sold_in_two_countries'),
            $this->sellerOf(product: $one) === $this->sellerOf(product: $other) => translate('both_products_are_of_one_seller'),
            $offers->isNotEmpty() && ProductCardOffer::query()->withoutGlobalScopes()->where('product_card_id', $cards->first())
                ->where('seller_id', $this->sellerOf(product: $offers->has($one->id) ? $other : $one))->exists() => translate('this_seller_has_an_offer_on_the_card_already'),
            default => null,
        };
        if ($why !== null) {
            throw CardCannotBeJoinedException::because(words: $why);
        }
    }

    private function newCard(Product $face): ProductCard
    {
        return ProductCard::query()->create([
            'storefront_country' => $this->countryOf(product: $face), 'name' => $face->getRawOriginal('name'), 'brand_id' => $face->brand_id, 'category_id' => $face->category_id,
            'barcode' => $face->barcode, 'pictured_by' => $face->id, 'variants' => VariantsOfACard::of(product: $face),
        ]);
    }

    private function add(ProductCard $card, Product $product, int $adminId, ?array $chosen): void
    {
        ProductCardOffer::query()->create([
            'product_card_id' => $card->id, 'product_id' => $product->id, 'seller_id' => $this->sellerOf(product: $product), 'joined_by' => $adminId,
            'variants' => VariantsOfACard::matched(ofTheCard: $card->variants ?? [], product: $product, chosen: $chosen),
        ]);
    }

    private function decide(ProductCardRequest $request, string $status, int $adminId, ?string $reason = null): void
    {
        $request->update(['status' => $status, 'reason' => $reason, 'waits_as' => null, 'decided_by' => $adminId, 'decided_at' => now()]);
    }

    /** @return list<int> */
    private function numbersOn(ProductCard $card): array
    {
        return ProductCardOffer::query()->withoutGlobalScopes()->where('product_card_id', $card->id)->orderBy('product_id')->pluck('product_id')->map(intval(...))->all();
    }

    /** A line for each seller of the card, each of whom reads their own and nobody else's. */
    private function tell(string $action, ProductCard $card, ?array $before, ?array $after): void
    {
        $sellers = ProductCardOffer::query()->withoutGlobalScopes()->where('product_card_id', $card->id)->pluck('seller_id');
        foreach ($sellers as $sellerId) {
            $this->write(action: $action, subject: $card, before: $before, after: $after, country: $card->storefront_country, sellerId: (int) $sellerId);
        }
    }

    private function write(string $action, object $subject, ?array $before, ?array $after, ?string $country, ?int $sellerId): void
    {
        $this->audit->recordOrFail(action: $action, subject: $subject, before: $before, after: $after, context: ['seller_id' => (int) $sellerId], country: $country);
    }

    private function sellerOf(Product $product): int
    {
        return $product->added_by === 'seller' ? (int) $product->user_id : ProductCardOffer::THE_SHOP_ITSELF;
    }

    private function countryOf(Product $product): string
    {
        return $product->storefront_country ?: HomeCountry::code();
    }
}
