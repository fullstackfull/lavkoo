<?php

namespace App\Services\Fulfillment\Depots;

use App\Models\CarrierPlace;
use App\Models\InventoryLocation;
use App\Models\InventoryReservation;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Services\SalesChannels\Inventory\ReservationService;
use Illuminate\Support\Facades\DB;

/** Promises the units of a parcel out of one place. The last unit is promised once, however many ask for it at the same moment. */
class PromisesAtAPlace
{
    public function __construct(private readonly StockInPlaces $stock, private readonly ReservationService $promises)
    {
    }

    /** Every line of the parcel, or none of them. */
    public function promiseParcel(CarrierPlace $place, ProviderFulfillment $parcel): bool
    {
        if ($parcel->provider !== $place->provider || CarrierDesks::accountKeyOf($parcel) !== $place->account_key) {
            return false;
        }

        // Read before the transaction, so that the lock is still the first thing asked inside it.
        $lines = $parcel->items()->orderBy('product_id')->orderBy('id')->get();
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
    public function promise(CarrierPlace $place, ProviderFulfillmentItem $line): bool
    {
        if (!$place->is_active || $place->inventory_location_id === null || !$place->pattern->mayHoldTheGoods()) {
            return false;
        }

        return DB::transaction(function () use ($place, $line): bool {
            // The first statement is the lock: what another promise committed meanwhile is read after it and not before.
            InventoryLocation::query()->withoutGlobalScopes()->whereKey($place->inventory_location_id)->lockForUpdate()->value('id');
            $key = self::keyOf($place, $line);
            $known = InventoryReservation::query()->where('order_id', $line->order_id)->where('reservation_key', 'like', 'carrier-place:%:line:' . $line->order_detail_id)->lockForUpdate()->get()->keyBy('reservation_key');
            $standing = $known->whereIn('state', [InventoryReservation::RESERVED, InventoryReservation::COMMITTED]);
            if ($standing->isNotEmpty()) {
                return $standing->has($key);
            }
            $this->stock->followTheParcels($place, $line->product_id, $line->variant_key);
            $free = $this->stock->of($place, $line->product_id, $line->variant_key, forWriting: true)->free;
            if ($free === null || $free < $line->quantity) {
                return false;
            }
            $known->has($key)
                ? $known[$key]->forceFill(['state' => InventoryReservation::RESERVED, 'quantity' => $line->quantity, 'released_at' => null, 'release_reason' => null])->save()
                : $this->promises->reserve(key: $key, locationId: $place->inventory_location_id, productId: $line->product_id, variantKey: $line->variant_key, quantity: $line->quantity, sku: $line->external_sku ?? $line->sku, orderId: $line->order_id);

            return true;
        }, attempts: 3);
    }

    /** The parcel is not sent from here after all. */
    public function takeBack(CarrierPlace $place, ProviderFulfillment $parcel): void
    {
        foreach ($parcel->items as $line) {
            $this->promises->release(self::keyOf($place, $line), reason: 'sent_from_another_place');
        }
    }

    private static function keyOf(CarrierPlace $place, ProviderFulfillmentItem $line): string
    {
        return sprintf(StockInPlaces::KEY_OF_A_PROMISE, $place->id, $line->order_detail_id);
    }
}
