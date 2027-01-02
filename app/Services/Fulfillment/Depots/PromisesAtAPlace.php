<?php

namespace App\Services\Fulfillment\Depots;

use App\Models\CarrierPlace;
use App\Models\InventoryLocation;
use App\Models\InventoryReservation;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Services\SalesChannels\Inventory\ReservationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Promises the units of a parcel out of one place. The last unit is promised once, however many ask for it at the same moment. */
class PromisesAtAPlace
{
    public function __construct(private readonly StockInPlaces $stock, private readonly ReservationService $promises, private readonly CarrierDesks $desks)
    {
    }

    /** Every line of the parcel, or none of them. */
    public function promiseParcel(CarrierPlace $place, ProviderFulfillment $parcel): bool
    {
        if ($parcel->provider !== $place->provider || CarrierDesks::accountKeyOf($parcel) !== $place->account_key) {
            return false;
        }

        $leavesFrom = $this->desks->parcels($parcel->provider)?->leavesFrom($parcel);
        if ($leavesFrom !== null && $leavesFrom !== $place->place_code) {
            return false;
        }

        // Read before the transaction, so that the lock is still the first thing asked inside it.
        $lines = $this->linesOf($parcel);
        if ($lines->isEmpty()) {
            return false;
        }
        try {
            DB::transaction(function () use ($place, $lines): void {
                foreach ($lines as $line) {
                    $this->promise($place, $line) || throw new NotDone(translate('this_place_has_not_enough_of_every_product'));
                }
            }, attempts: 3);
        } catch (NotDone) {
            return false;
        }

        return true;
    }

    /** @return bool false where the place holds no goods, has not that many free, or nobody knows how many it has */
    private function promise(CarrierPlace $place, LineOfAParcel $line): bool
    {
        if ($line->productId === null || !$place->is_active || $place->inventory_location_id === null || !$place->pattern->mayHoldTheGoods()) {
            return false;
        }

        return DB::transaction(function () use ($place, $line): bool {
            // The first statement is the lock: what another promise committed meanwhile is read after it and not before.
            InventoryLocation::query()->withoutGlobalScopes()->whereKey($place->inventory_location_id)->lockForUpdate()->value('id');
            $key = self::keyOf($place, $line);
            $known = InventoryReservation::query()->where('order_id', $line->orderId)->where('reservation_key', 'like', 'carrier-place:%:parcel:' . $line->parcelId . ':line:' . $line->orderLineId)->lockForUpdate()->get()->keyBy('reservation_key');
            $standing = $known->whereIn('state', [InventoryReservation::RESERVED, InventoryReservation::COMMITTED]);
            if ($standing->isNotEmpty()) {
                return $standing->has($key);
            }
            $this->stock->followTheParcels($place, $line->productId, $line->variantKey);
            $free = $this->stock->of($place, $line->productId, $line->variantKey, forWriting: true)->free;
            if ($free === null || $free < $line->units) {
                return false;
            }
            $known->has($key)
                ? $known[$key]->forceFill(['state' => InventoryReservation::RESERVED, 'quantity' => $line->units, 'released_at' => null, 'release_reason' => null])->save()
                : $this->promises->reserve(key: $key, locationId: $place->inventory_location_id, productId: $line->productId, variantKey: $line->variantKey, quantity: $line->units, sku: $line->sku, orderId: $line->orderId);

            return true;
        }, attempts: 3);
    }

    /** The parcel is not sent from here after all. */
    public function takeBack(CarrierPlace $place, ProviderFulfillment $parcel): void
    {
        foreach ($this->linesOf($parcel) as $line) {
            $this->promises->release(self::keyOf($place, $line), reason: 'sent_from_another_place');
        }
    }

    /** @return Collection<int, LineOfAParcel> in one order for everybody, so that two parcels never wait for each other */
    private function linesOf(ProviderFulfillment $parcel): Collection
    {
        $known = $this->desks->parcels($parcel->provider)?->linesOf($parcel) ?? [];
        $lines = $known !== [] ? collect($known) : $parcel->items()->get()->toBase()->map(static fn (ProviderFulfillmentItem $item): LineOfAParcel => new LineOfAParcel(
            parcelId: (int) $parcel->id,
            orderId: (int) $item->order_id,
            orderLineId: (int) $item->order_detail_id,
            productId: (int) $item->product_id,
            variantKey: (string) $item->variant_key,
            units: (int) $item->quantity,
            sku: $item->external_sku ?? $item->sku,
        ));

        return $lines->sortBy([['productId', 'asc'], ['orderLineId', 'asc']])->values();
    }

    private static function keyOf(CarrierPlace $place, LineOfAParcel $line): string
    {
        return sprintf(StockInPlaces::KEY_OF_A_PROMISE, $place->id, $line->parcelId, $line->orderLineId);
    }
}
