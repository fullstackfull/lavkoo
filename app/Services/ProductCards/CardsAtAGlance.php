<?php

namespace App\Services\ProductCards;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

/** How many sellers a card has and what customers say over all its offers, asked once for all the products of a page and only when the first of them is drawn. */
final readonly class CardsAtAGlance
{
    private const ASKED = 'product_cards.asked';
    private const KNOWN = 'product_cards.known';

    public function __construct(private ProductCards $cards)
    {
    }

    /** @param list<int> $productIds */
    public function expect(array $productIds): void
    {
        if (!$this->cards->areOn()) {
            return;
        }
        request()->attributes->set(self::ASKED, request()->attributes->get(self::ASKED, []) + array_fill_keys(array_map(intval(...), $productIds), true));
    }

    /** @return array{id: int, sellers: int, rating: float, reviews: int}|null nothing for a product that stands alone, or that is on a list of its own */
    public function of(int $productId): ?array
    {
        $asked = request()->attributes->get(self::ASKED, []);
        if (!isset($asked[$productId])) {
            return null;
        }

        $known = request()->attributes->get(self::KNOWN, []);
        if (!array_key_exists($productId, $known)) {
            $wanted = array_keys(array_diff_key($asked, $known));
            $known += $this->read(productIds: $wanted) + array_fill_keys($wanted, null);
            request()->attributes->set(self::KNOWN, $known);
        }

        return $known[$productId];
    }

    /** @return array<int, array{id: int, sellers: int, rating: float, reviews: int}> */
    private function read(array $productIds): array
    {
        $reviews = DB::table('reviews')->where('status', 1)->whereNull('delivery_man_id')
            ->whereIn('product_id', DB::table('product_card_offers')->select('product_id'))
            ->groupBy('product_id')->selectRaw('product_id, count(*) as many, sum(rating) as total');

        return DB::table('product_card_offers as asked')
            ->join('product_card_offers as offers', 'offers.product_card_id', '=', 'asked.product_card_id')
            ->leftJoinSub($reviews, 'said', 'said.product_id', '=', 'offers.product_id')
            ->whereIntegerInRaw('asked.product_id', $productIds)
            ->whereIn('offers.product_id', Product::active()->withoutGlobalScope('translate')->select('products.id')->toBase())
            ->groupBy('asked.product_id', 'asked.product_card_id')
            ->havingRaw('count(*) > 1')
            ->selectRaw('asked.product_id, asked.product_card_id, count(*) as sellers, coalesce(sum(said.many), 0) as reviews, coalesce(sum(said.total), 0) as total')
            ->get()->mapWithKeys(static fn (object $card): array => [(int) $card->product_id => [
                'id' => (int) $card->product_card_id,
                'sellers' => (int) $card->sellers,
                'rating' => $card->reviews > 0 ? round($card->total / $card->reviews, 1) : 0.0,
                'reviews' => (int) $card->reviews,
            ]])->all();
    }
}
