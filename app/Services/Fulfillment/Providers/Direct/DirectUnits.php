<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Models\DirectParcelUnit;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedHolds;
use Illuminate\Support\Collection;

/** The same units and the same rule as for every other carrier, seen from the other side: what they hold is not free here. */
class DirectUnits extends UnitsOfAnOrder
{
    public function inParcels(int $orderId): Collection
    {
        return DirectHolds::of($orderId);
    }

    public function heldElsewhere(int $orderId): Collection
    {
        return parent::inParcels($orderId)->concat(EntrustedHolds::of($orderId));
    }

    public function of(ProviderFulfillment $shipment): Collection
    {
        return DirectParcelUnit::where('provider_fulfillment_id', $shipment->id)->orderBy('id')->get();
    }
}
