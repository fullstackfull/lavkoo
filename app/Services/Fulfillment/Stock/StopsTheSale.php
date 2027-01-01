<?php

namespace App\Services\Fulfillment\Stock;

use App\Models\CarrierPlace;
use App\Models\InventoryLocation;
use App\Models\Product;
use App\Models\StockPlaceRule;

/**
 * Stops the sale of what a shop's own rules keep from being sold: a count older than it trusts, goods that expire too soon. Without a rule it says nothing,
 * and where a place without a rule still has enough, neither.
 */
class StopsTheSale
{
    public function __construct(private readonly GoodsInEveryPlace $goods)
    {
    }

    public function of(Product $product, string $variantKey, int $units): bool
    {
        if ($product->product_type !== 'physical' || !$this->someRuleStops()) {
            return false;
        }
        $places = $this->goods->of($product, $variantKey)->filter(static fn (GoodsAtAPlace $goods): bool => $goods->place->storefront_sellable && !$goods->isAnImage());
        $isHeldBack = $places->contains(static fn (GoodsAtAPlace $goods): bool => $goods->stopsTheSale() || ($goods->rule?->shortest_life_days !== null && $goods->stopped + $goods->expired > 0));

        return $isHeldBack && $places->sum('available') < $units;
    }

    /** A parcel is not booked out of a place whose count nobody can trust any more. */
    public function isTooOldAt(CarrierPlace $place, int $productId, string $variantKey): bool
    {
        $rule = StockPlaceRule::isReady() && $place->inventory_location_id !== null ? StockPlaceRule::query()->where('inventory_location_id', $place->inventory_location_id)->where('stops_when_old', true)->first() : null;
        if ($rule === null) {
            return false;
        }
        $product = Product::withoutGlobalScopes()->find($productId);

        return $product === null || ($this->goods->of($product, $variantKey)->first(static fn (GoodsAtAPlace $goods): bool => $goods->place->id === $place->inventory_location_id)?->stopsTheSale() ?? true);
    }

    private function someRuleStops(): bool
    {
        return StockPlaceRule::isReady() && StockPlaceRule::query()->where(static fn ($any) => $any->where('stops_when_old', true)->orWhereNotNull('shortest_life_days'))
            ->whereIn('inventory_location_id', InventoryLocation::query()->withoutGlobalScopes()->active()->select('id'))->exists();
    }
}
