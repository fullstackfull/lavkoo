<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\DirectParcel;
use App\Models\DirectParcelUnit;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Providers\Oto\OtoUnits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which units of an order lie in a parcel of any company spoken to directly. One count for all of them and for both of their services: a unit that an order
 * to a warehouse brings to the customer is not free for a courier as well.
 */
class DirectUnits extends OtoUnits
{
    /** @return Collection<int, DirectParcelUnit> */
    public function inParcels(int $orderId): Collection
    {
        return DirectParcelUnit::query()
            ->join('provider_fulfillments', 'provider_fulfillments.id', '=', 'direct_parcel_units.provider_fulfillment_id')
            ->join('direct_parcels', 'direct_parcels.provider_fulfillment_id', '=', 'direct_parcel_units.provider_fulfillment_id')
            ->where('direct_parcel_units.order_id', $orderId)
            ->where(static fn (Builder $holds): Builder => $holds->where('provider_fulfillments.status', '!=', FulfillmentStatus::Cancelled->value)
                ->orWhere('direct_parcels.state', DirectParcel::ASKED))
            ->get(['direct_parcel_units.*']);
    }

    /** @return Collection<int, DirectParcelUnit> */
    public function of(ProviderFulfillment $shipment): Collection
    {
        return DirectParcelUnit::where('provider_fulfillment_id', $shipment->id)->orderBy('id')->get();
    }
}
