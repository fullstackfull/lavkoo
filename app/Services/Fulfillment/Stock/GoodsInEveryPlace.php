<?php

namespace App\Services\Fulfillment\Stock;

use App\Models\CarrierPlace;
use App\Models\InventoryLocation;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockPlaceRule;
use App\Services\Fulfillment\Depots\StockInPlaces;
use App\Services\Marketplace\Batches\BatchesFollowTheStock;
use App\Services\SalesChannels\Inventory\LocationStockReader;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Where the units of a thing are, place by place, each of them counted once. The figures are read where they are counted (the shelf of the shop, the supplier,
 * the company, a channel) and nothing is written or kept here.
 */
class GoodsInEveryPlace
{
    public function __construct(private readonly LocationStockReader $shelves, private readonly StockInPlaces $atCarriers)
    {
    }

    /** @return Collection<int, GoodsAtAPlace> the places that know something of it */
    public function of(Product $product, string $variantKey = ''): Collection
    {
        $rules = StockPlaceRule::isReady() ? StockPlaceRule::query()->get()->keyBy('inventory_location_id') : collect();
        $carriers = CarrierPlace::query()->whereNotNull('inventory_location_id')->get()->keyBy('inventory_location_id');

        return InventoryLocation::query()->active()->orderBy('id')->get()->toBase()
            ->map(fn (InventoryLocation $place): GoodsAtAPlace => $this->at($place, $rules->get($place->id), $carriers, $product, $variantKey))
            ->filter(static fn (GoodsAtAPlace $goods): bool => $goods->standing !== null || $goods->readAt !== null || $goods->arriving + $goods->returned + $goods->held + $goods->damaged > 0)->values();
    }

    /**
     * The units of all places by whose they are. The image of a shelf adds nothing to it.
     *
     * @param Collection<int, GoodsAtAPlace> $places
     * @return Collection<string, array<string, int>>
     */
    public static function together(Collection $places): Collection
    {
        return $places->reject(static fn (GoodsAtAPlace $goods): bool => $goods->isAnImage())->groupBy(static fn (GoodsAtAPlace $goods): string => $goods->goodsOf())
            ->map(static fn (Collection $same): array => collect(['standing', 'available', 'held', 'arriving', 'damaged', 'stopped', 'expired', 'returned'])
                ->mapWithKeys(static fn (string $state): array => [$state => (int) $same->sum($state)])->all());
    }

    private function at(InventoryLocation $place, ?StockPlaceRule $rule, Collection $carriers, Product $product, string $variantKey): GoodsAtAPlace
    {
        $dated = $this->dated($place, $carriers, $rule, $product, $variantKey);
        $carrier = $carriers->get($place->id);
        if ($carrier !== null) {
            $there = $this->atCarriers->of($carrier, (int) $product->id, $variantKey);

            return new GoodsAtAPlace(
                place: $place, rule: $rule, standing: $there->onHand, held: $there->reserved, returned: $there->waitingForALook, damaged: $there->unfit, expired: $dated['expired'],
                calledBackOrTooShort: $dated['not_for_sale'], arriving: $there->comingIn, readAt: $there->readAt,
                isOld: $rule?->trusted_hours === null ? $there->isOld : self::isOlder($there->readAt, $rule->trusted_hours),
            );
        }
        $there = $this->shelves->availability($place, (int) $product->id, $variantKey);
        if ($there->available === null && $place->type === InventoryLocation::TYPE_OWN) {
            $there = $this->shelves->ofProduct($place, $product, $variantKey);
        }
        $balance = $place->provider === null ? $place->balances()->where('product_id', $product->id)->where('variant_key', $variantKey)->first() : null;

        return new GoodsAtAPlace(
            place: $place, rule: $rule, standing: $there->available, held: $there->inFlight, returned: 0, damaged: 0, expired: $dated['expired'],
            calledBackOrTooShort: $dated['not_for_sale'], arriving: (int) $balance?->inbound, readAt: $there->syncedAt,
            isOld: $there->syncedAt !== null && self::isOlder($there->syncedAt, $rule?->trusted_hours ?? self::hoursByDefault()),
        );
    }

    /**
     * Units whose batch has run out, and those that were called back or live too short to be sold. Only batches somebody wrote a day on are judged.
     *
     * @return array{expired: int, not_for_sale: int}
     */
    private function dated(InventoryLocation $place, Collection $carriers, ?StockPlaceRule $rule, Product $product, string $variantKey): array
    {
        $carrier = $carriers->get($place->id);
        if (!BatchesFollowTheStock::isReady() || ($carrier === null ? $place->type !== InventoryLocation::TYPE_OWN : $carrier->warehouse_id === null)) {
            return ['expired' => 0, 'not_for_sale' => 0];
        }
        $ofCarriers = $carriers->pluck('warehouse_id')->filter()->all();
        $batches = ProductBatch::withoutGlobalScopes()->where('product_id', $product->id)->where('quantity', '>', 0)
            ->when($variantKey !== '', static fn ($query) => $query->where('variant', $variantKey))
            ->when($carrier !== null, static fn ($query) => $query->where('warehouse_id', $carrier->warehouse_id))
            ->when($carrier === null && $ofCarriers !== [], static fn ($query) => $query->where(static fn ($own) => $own->whereNull('warehouse_id')->orWhereNotIn('warehouse_id', $ofCarriers)))->get();
        $expired = $batches->filter(static fn (ProductBatch $batch): bool => $batch->isExpired());
        $lastDay = $rule?->shortest_life_days === null ? null : today()->addDays($rule->shortest_life_days);

        return [
            'expired' => (int) $expired->sum('quantity'),
            'not_for_sale' => (int) $batches->diff($expired)->filter(static fn (ProductBatch $batch): bool => !$batch->mayBeSold()
                || ($lastDay !== null && $batch->expiry_date !== null && $batch->expiry_date->lt($lastDay)))->sum('quantity'),
        ];
    }

    private static function isOlder(?CarbonInterface $readAt, int $hours): bool
    {
        return $readAt === null || $readAt->lt(now()->subHours($hours));
    }

    private static function hoursByDefault(): int
    {
        return max(1, (int) ceil((int) config('sales_channels.stock.stale_after_minutes', 180) / 60));
    }
}
