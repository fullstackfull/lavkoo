<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Models\EntrustedParcelUnit;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use App\Services\Fulfillment\Providers\Direct\DirectHolds;
use Illuminate\Support\Collection;

/**
 * Which units of an order lie in a parcel of Bosta or Flextock. One count for both companies and for all their services: a unit that an order
 * to a warehouse brings to the customer is not free for a courier as well.
 */
class EntrustedUnits extends UnitsOfAnOrder
{
    /** @return Collection<int, EntrustedParcelUnit> */
    public function inParcels(int $orderId): Collection
    {
        return EntrustedHolds::of($orderId);
    }

    public function heldElsewhere(int $orderId): Collection
    {
        return parent::inParcels($orderId)->concat(DirectHolds::of($orderId));
    }

    /** @return Collection<int, EntrustedParcelUnit> */
    public function of(ProviderFulfillment $shipment): Collection
    {
        return EntrustedParcelUnit::where('provider_fulfillment_id', $shipment->id)->orderBy('id')->get();
    }
}
