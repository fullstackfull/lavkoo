<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\EntrustedParcel;
use App\Models\EntrustedParcelUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The units of an order that lie in a parcel of Bosta or Flextock. Whoever else sends parcels asks it, so that no unit has two senders. */
final class EntrustedHolds
{
    /** @return Collection<int, EntrustedParcelUnit> */
    public static function of(int $orderId): Collection
    {
        if (!EntrustedCompanies::wereEverOpened() || !EntrustedSchema::ready()) {
            return collect();
        }

        return EntrustedParcelUnit::query()
            ->join('provider_fulfillments', 'provider_fulfillments.id', '=', 'entrusted_parcel_units.provider_fulfillment_id')
            ->join('entrusted_parcels', 'entrusted_parcels.provider_fulfillment_id', '=', 'entrusted_parcel_units.provider_fulfillment_id')
            ->where('entrusted_parcel_units.order_id', $orderId)
            ->where(static fn (Builder $holds): Builder => $holds->where('provider_fulfillments.status', '!=', FulfillmentStatus::Cancelled->value)
                ->orWhere('entrusted_parcels.state', EntrustedParcel::ASKED))
            ->get(['entrusted_parcel_units.*']);
    }
}
