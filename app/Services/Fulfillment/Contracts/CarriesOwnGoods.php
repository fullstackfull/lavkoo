<?php

namespace App\Services\Fulfillment\Contracts;

use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Data\MoneyAssessment;
use App\Services\Fulfillment\Support\ProviderConfig;

/**
 * For a carrier that takes the shop's own goods, in several parcels if need be. An item row names one carrier for a whole line and stays for good, so
 * such a carrier keeps the units of each parcel itself, and answers here what a parcel is worth and what cash is collected with it.
 */
interface CarriesOwnGoods
{
    public function moneyOf(Order $order, ProviderFulfillment $shipment, ProviderConfig $account): MoneyAssessment;

    /** Whether every unit this shop sends by itself is in a parcel, so that "all parcels arrived" may be read as "the order arrived". */
    public function everyUnitIsInAParcel(int $orderId): bool;
}
