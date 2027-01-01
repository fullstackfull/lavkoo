<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Models\EntrustedParcelUnit;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Providers\Direct\DirectHolds;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use App\Services\Fulfillment\Providers\Oto\OtoUnits;
use Illuminate\Support\Collection;

/**
 * Which units of an order lie in a parcel of Bosta or Flextock. One count for both companies and for all their services: a unit that an order
 * to a warehouse brings to the customer is not free for a courier as well.
 */
class EntrustedUnits extends OtoUnits
{
    /** @return Collection<int, EntrustedParcelUnit> */
    public function inParcels(int $orderId): Collection
    {
        return EntrustedHolds::of($orderId);
    }

    public function heldElsewhere(int $orderId): Collection
    {
        return (OtoSchema::ready() ? parent::inParcels($orderId)->toBase() : collect())->concat(DirectHolds::of($orderId));
    }

    /** @return Collection<int, EntrustedParcelUnit> */
    public function of(ProviderFulfillment $shipment): Collection
    {
        return EntrustedParcelUnit::where('provider_fulfillment_id', $shipment->id)->orderBy('id')->get();
    }
}
