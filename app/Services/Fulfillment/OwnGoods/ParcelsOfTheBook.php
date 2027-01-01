<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\CarrierParcel;
use App\Models\CarrierParcelStep;
use App\Models\CarrierParcelUnit;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Contracts\KnowsItsParcels;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\LineOfAParcel;

/** What the desk of goods, stock and money has to know of a parcel, for every company that keeps no book of its own. */
class ParcelsOfTheBook implements KnowsItsParcels
{
    public function __construct(private readonly string $provider, private readonly CarrierDesks $desks)
    {
    }

    public function linesOf(ProviderFulfillment $parcel): array
    {
        return !CarrierParcelSchema::ready() ? [] : CarrierParcelUnit::where('provider_fulfillment_id', $parcel->id)->orderBy('id')->get()->map(static fn (CarrierParcelUnit $unit): LineOfAParcel => new LineOfAParcel(
            parcelId: (int) $parcel->id,
            orderId: (int) $unit->order_id,
            orderLineId: (int) $unit->order_detail_id,
            productId: $unit->product_id === null ? null : (int) $unit->product_id,
            variantKey: $unit->variant_key,
            units: $unit->quantity,
            sku: $unit->sku,
        ))->all();
    }

    public function leavesFrom(ProviderFulfillment $parcel): ?string
    {
        return CarrierParcelSchema::ready() ? (CarrierParcel::where('provider_fulfillment_id', $parcel->id)->value('leaves_from') ?: null) : null;
    }

    public function placesOf(string $accountKey): array
    {
        return collect((array) $this->desks->account($this->provider, $accountKey)->get('pickup_places'))
            ->filter(static fn (mixed $place): bool => is_array($place) && ($place['code'] ?? '') !== '' && filter_var($place['is_used'] ?? false, FILTER_VALIDATE_BOOLEAN))
            ->mapWithKeys(static fn (array $place): array => [(string) $place['code'] => (string) ($place['name'] ?? $place['company'] ?? $place['code'])])->all();
    }

    public function parcelsComingBackAs(string $accountKey, array $names): array
    {
        return !CarrierParcelSchema::ready() ? [] : CarrierParcelStep::whereIn('external_key', $names)->whereIn('kind', [StepOfAParcel::BringBack->value, StepOfAParcel::Exchange->value, StepOfAParcel::CollectCash->value])
            ->whereIn('provider_fulfillment_id', CarrierParcel::where('provider', $this->provider)->where('account_key', $accountKey)->select('provider_fulfillment_id'))
            ->pluck('provider_fulfillment_id')->map(intval(...))->unique()->values()->all();
    }
}
