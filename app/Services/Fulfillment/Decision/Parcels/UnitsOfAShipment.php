<?php

namespace App\Services\Fulfillment\Decision\Parcels;

use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Contracts\TellsTheUnitsOfAParcel;
use Illuminate\Support\Collection;

/** Which units of which order lines a shipment carries, whatever company it is with and in whatever book that company keeps them. */
final class UnitsOfAShipment
{
    /** @return array<int, int> units by order line; empty where nobody can tell */
    public static function of(ProviderFulfillment $shipment): array
    {
        /** @var class-string<TellsTheUnitsOfAParcel>|null $ownGoods */
        $ownGoods = config("fulfillment.providers.{$shipment->provider}.units_of_own_goods");
        $units = $ownGoods === null ? $shipment->loadMissing('items')->items : app($ownGoods)->of($shipment);

        return $units->groupBy('order_detail_id')->map(static fn (Collection $ofOneLine): int => (int) $ofOneLine->sum('quantity'))->all();
    }
}
