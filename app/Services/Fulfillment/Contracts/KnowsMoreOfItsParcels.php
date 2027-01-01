<?php

namespace App\Services\Fulfillment\Contracts;

use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Data\MoneyAssessment;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\OwnGoods\BoxOfAParcel;
use App\Services\Fulfillment\OwnGoods\FactsOfAParcel;
use App\Services\Fulfillment\OwnGoods\ParcelPlan;
use Illuminate\Support\Collection;

/** A company whose parcels need more than the shared book keeps: its own word for a city, a weight, a service of the agreement. Named by `facts_of_a_parcel`. */
interface KnowsMoreOfItsParcels
{
    /**
     * Asked before anything is locked or written, so the company itself may be asked.
     *
     * @param Collection<int, object> $lines of {@see \App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder::linesOf()}
     * @param array<int, int> $units by order line
     *
     * @throws NotDone where the company does not take this parcel
     */
    public function factsOf(ParcelPlan $plan, Collection $lines, array $units, MoneyAssessment $money): FactsOfAParcel;

    /** Kept beside the shipment, in the transaction that makes it or decides anew for it. */
    public function keep(ProviderFulfillment $shipment, FactsOfAParcel $facts): void;

    /** What was measured of a parcel that is there. */
    public function boxOf(ProviderFulfillment $shipment): BoxOfAParcel;
}
