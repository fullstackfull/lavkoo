<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\DirectParcel;
use App\Models\DirectParcelUnit;
use Illuminate\Support\Collection;

/**
 * The units of an order that are in a parcel of a direct carrier. Whoever else sends goods of the same order asks this first: a unit is in one parcel, and
 * a parcel has one booking, whichever way the carrier is reached.
 */
final class DirectHolds
{
    /** @return Collection<int, DirectParcelUnit> */
    public static function of(int $orderId): Collection
    {
        if (!DirectSchema::ready()) {
            return collect();
        }

        return DirectParcelUnit::query()
            ->join('provider_fulfillments', 'provider_fulfillments.id', '=', 'direct_parcel_units.provider_fulfillment_id')
            ->join('direct_parcels', 'direct_parcels.id', '=', 'direct_parcel_units.direct_parcel_id')
            ->where('direct_parcel_units.order_id', $orderId)
            ->where('direct_parcels.direction', DirectParcel::DELIVERY)
            // Cancelled here while nobody knows whether it was booked there: it can still be carried, so its units stay with it.
            ->where(static fn ($holds) => $holds->where('provider_fulfillments.status', '!=', FulfillmentStatus::Cancelled->value)
                ->orWhere('direct_parcels.booking_state', DirectParcel::ASKED))
            ->get(['direct_parcel_units.*']);
    }
}
