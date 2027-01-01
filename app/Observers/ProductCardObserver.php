<?php

namespace App\Observers;

use App\Models\Product;
use App\Services\ProductCards\JoiningOfOffers;
use App\Services\ProductCards\PlacesOfOffers;
use App\Services\ProductCards\ProductCards;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The place of an offer goes by its price and its delivery: when a seller changes either, the card is worked out again. A deleted product leaves its card. */
class ProductCardObserver
{
    private const WATCHED = ['unit_price', 'discount', 'discount_type', 'shipping_cost', 'category_ids'];

    public function __construct(private readonly ProductCards $cards)
    {
    }

    public function updated(Product $product): void
    {
        if ($product->wasChanged(self::WATCHED) && $this->cards->areOn()) {
            DB::afterCommit(static fn () => rescue(static fn () => app(PlacesOfOffers::class)->refreshAround(productId: (int) $product->id)));
        }
    }

    public function deleted(Product $product): void
    {
        if (Schema::hasTable('product_card_offers')) {
            app(JoiningOfOffers::class)->forget(productId: (int) $product->id);
        }
    }
}
