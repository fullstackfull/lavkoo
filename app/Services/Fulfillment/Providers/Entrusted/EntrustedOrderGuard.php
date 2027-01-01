<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Models\Order;
use App\Services\Fulfillment\Providers\Oto\OtoOrderGuard;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use App\Services\Fulfillment\Providers\Oto\OtoUnits;

/** One sender for each unit. The same orders are refused as by OTO, and here one that OTO holds a parcel of. */
class EntrustedOrderGuard extends OtoOrderGuard
{
    protected function isWithAnotherConnector(Order $order): bool
    {
        return OtoSchema::ready() && app(OtoUnits::class)->inParcels((int) $order->id)->isNotEmpty();
    }
}
