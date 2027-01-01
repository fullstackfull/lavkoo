<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\EntrustedParcel;
use App\Models\EntrustedParcelUnit;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Providers\Oto\OtoUnits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which units of an order lie in a parcel of any company spoken to directly. One count for all of them and for both of their services: a unit that an order
 * to a warehouse brings to the customer is not free for a courier as well.
 */
class EntrustedUnits extends OtoUnits
{
    /** @return Collection<int, EntrustedParcelUnit> */
    public function inParcels(int $orderId): Collection
    {
        return EntrustedParcelUnit::query()
            ->join('provider_fulfillments', 'provider_fulfillments.id', '=', 'entrusted_parcel_units.provider_fulfillment_id')
            ->join('entrusted_parcels', 'entrusted_parcels.provider_fulfillment_id', '=', 'entrusted_parcel_units.provider_fulfillment_id')
            ->where('entrusted_parcel_units.order_id', $orderId)
            ->where(static fn (Builder $holds): Builder => $holds->where('provider_fulfillments.status', '!=', FulfillmentStatus::Cancelled->value)
                ->orWhere('entrusted_parcels.state', EntrustedParcel::ASKED))
            ->get(['entrusted_parcel_units.*']);
    }

    /** @return Collection<int, EntrustedParcelUnit> */
    public function of(ProviderFulfillment $shipment): Collection
    {
        return EntrustedParcelUnit::where('provider_fulfillment_id', $shipment->id)->orderBy('id')->get();
    }
}
