<?php

namespace App\Services\Fulfillment\Contracts;

use App\Models\ProviderFulfillment;
use Illuminate\Support\Collection;

/** Which units of an order lie in a shipment of the shop's own goods. A company names its answer as `units_of_own_goods` in `config/fulfillment.php`. */
interface TellsTheUnitsOfAParcel
{
    /** @return Collection<int, object> rows with `order_detail_id` and `quantity` */
    public function of(ProviderFulfillment $shipment): Collection;
}
