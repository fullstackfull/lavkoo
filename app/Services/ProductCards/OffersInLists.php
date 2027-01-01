<?php

namespace App\Services\ProductCards;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A list shows a card once, with its first offer. Whether an offer can be shown at all is asked of the list itself and of `Product::active()`, at the moment
 * the list is drawn: a seller, a product or a country that was stopped is out of the card with the next page.
 */
final readonly class OffersInLists
{
    public function __construct(private ProductCards $cards, private CardsAtAGlance $glance)
    {
    }

    /** Leaves of each card the first of the offers this list holds. To be asked after everything that narrows the list, and before it is ordered or cut. */
    public function once(Builder $products): Builder
    {
        if (!$this->cards->standOnce()) {
            return $products;
        }

        $held = (clone $products)->withoutGlobalScope('translate')->withoutEagerLoads()->reorder()->select('products.id');
        [$theirs, $mine] = [self::canBeBought(products: 'better_product'), self::canBeBought(products: 'products')];

        return $products->whereNotExists(static fn (QueryBuilder $better): QueryBuilder => $better->selectRaw('1')
            ->from('product_card_offers as own_offer')
            ->join('product_card_offers as better_offer', static fn (JoinClause $join): JoinClause => $join
                ->on('better_offer.product_card_id', '=', 'own_offer.product_card_id')->on('better_offer.product_id', '!=', 'own_offer.product_id'))
            ->join('products as better_product', 'better_product.id', '=', 'better_offer.product_id')
            ->whereColumn('own_offer.product_id', 'products.id')
            ->whereIn('better_offer.product_id', $held->toBase())
            ->whereRaw("($theirs > $mine OR ($theirs = $mine AND (better_offer.place < own_offer.place OR (better_offer.place = own_offer.place AND better_offer.product_id < own_offer.product_id))))"))
            ->afterQuery($this->willBeShown(...));
    }

    /**
     * The same products in the same order, each in the place of its card: for a list that was put together as numbers.
     *
     * @param list<int> $productIds
     * @return list<int>
     */
    public function firstOffersOf(array $productIds): array
    {
        if ($productIds === [] || !$this->cards->standOnce()) {
            return $productIds;
        }

        $first = $this->offersBeside(productIds: $productIds)->groupBy('asked')->map(static fn (Collection $offers): int => (int) $offers->first()->product_id);
        $shown = array_values(array_unique(array_map(static fn (int|string $id): int => $first[$id] ?? (int) $id, $productIds)));
        $this->glance->expect(productIds: $shown);

        return $shown;
    }

    /**
     * Of products that were read already, and kept for a while: each card once, with the first of its offers among them.
     *
     * @template TProducts
     * @param TProducts $products
     * @return TProducts
     */
    public function eachCardOnce(mixed $products): mixed
    {
        $shown = $products instanceof AbstractPaginator ? $products->getCollection() : $products;
        if (!$shown instanceof Collection || $shown->isEmpty() || !$this->cards->standOnce()) {
            return $products;
        }

        $here = $shown->pluck('id')->flip();
        $second = $this->offersBeside(productIds: $here->keys()->all())->groupBy('asked')
            ->filter(static fn (Collection $offers, int $asked): bool => (int) $offers->first(static fn (object $offer): bool => $here->has($offer->product_id))?->product_id !== $asked);
        $this->glance->expect(productIds: $here->keys()->all());
        $shown = $shown->reject(static fn (mixed $product): bool => $second->has($product['id']))->values();

        return $products instanceof AbstractPaginator ? (clone $products)->setCollection($shown) : $shown;
    }

    /**
     * What a search found, with the other offers of every card it found right behind: the words of one seller find the card, whoever stands first on it.
     *
     * @param list<int> $productIds
     * @return list<int>
     */
    public function withTheirCards(array $productIds): array
    {
        if ($productIds === [] || !$this->cards->standOnce()) {
            return $productIds;
        }

        $beside = $this->offersBeside(productIds: $productIds)->groupBy('asked')->map(static fn (Collection $offers): array => $offers->pluck('product_id')->map(intval(...))->all());

        return array_values(array_unique(array_merge(...array_map(static fn (int|string $id): array => [(int) $id, ...($beside[$id] ?? [])], $productIds))));
    }

    /** A list of products like this one names its article no second time. */
    public function withoutTheCardOf(Builder $products, Product $product): Builder
    {
        return $this->cards->standOnce()
            ? $products->whereNotIn('products.id', DB::table('product_card_offers')->select('product_id')
                ->whereIn('product_card_id', DB::table('product_card_offers')->select('product_card_id')->where('product_id', $product->id)))
            : $products;
    }

    /** @return Collection<int, object{asked: int, product_id: int}> the offers on sale of the cards these products stand on, the first of each card before the others */
    private function offersBeside(array $productIds): Collection
    {
        return Product::active()->withoutGlobalScope('translate')->withoutEagerLoads()->toBase()
            ->join('product_card_offers as offers', 'offers.product_id', '=', 'products.id')
            ->join('product_card_offers as asked_for', 'asked_for.product_card_id', '=', 'offers.product_card_id')
            ->whereIntegerInRaw('asked_for.product_id', $productIds)
            ->orderByRaw(self::canBeBought(products: 'products') . ' desc')->orderBy('offers.place')->orderBy('offers.product_id')
            ->get(['asked_for.product_id as asked', 'offers.product_id']);
    }

    private function willBeShown(mixed $products): void
    {
        if ($products instanceof Collection && $products->first() instanceof Product) {
            $this->glance->expect(productIds: $products->pluck('id')->all());
        }
    }

    /** 1 where a customer can buy it now: there is stock, and its shop is not closed. */
    public static function canBeBought(string $products): string
    {
        $now = now()->toDateTimeString();
        $closed = "SELECT shops.seller_id FROM shops WHERE shops.author_type <> 'admin' AND shops.seller_id IS NOT NULL AND (shops.temporary_close = 1 OR (shops.vacation_status = 1"
            . " AND (COALESCE(shops.vacation_duration_type, 'until_change') = 'until_change' OR (shops.vacation_start_date <= '$now' AND shops.vacation_end_date >= '$now'))))";
        $shopIsOpen = checkVendorAbility(type: 'inhouse', status: 'temporary_close') || checkVendorAbility(type: 'inhouse', status: 'vacation_status') ? '1 = 0' : '1 = 1';

        return "(CASE WHEN ($products.product_type = 'digital' OR $products.current_stock > 0)"
            . " AND (($products.added_by = 'admin' AND $shopIsOpen) OR ($products.added_by <> 'admin' AND $products.user_id NOT IN ($closed))) THEN 1 ELSE 0 END)";
    }
}
