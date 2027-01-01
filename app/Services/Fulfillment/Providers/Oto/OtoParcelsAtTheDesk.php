<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Models\OtoParcel;
use App\Models\OtoParcelUnit;
use App\Models\OtoPickupPlace;
use App\Models\OtoReturn;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Contracts\KnowsItsParcels;
use App\Services\Fulfillment\Depots\LineOfAParcel;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use Illuminate\Support\Facades\DB;

/** What the desk of goods, stock and money has to know of a parcel that was made for OTO. */
class OtoParcelsAtTheDesk implements KnowsItsParcels
{
    public function __construct(private readonly UnitsOfAnOrder $units)
    {
    }

    public function linesOf(ProviderFulfillment $parcel): array
    {
        if (!OtoSchema::ready()) {
            return [];
        }
        $units = $this->units->of($parcel);
        $variants = DB::table('order_details')->whereIn('id', $units->pluck('order_detail_id'))->pluck('variant', 'id');

        return $units->map(static fn (OtoParcelUnit $unit): LineOfAParcel => new LineOfAParcel(
            parcelId: (int) $parcel->id,
            orderId: (int) $unit->order_id,
            orderLineId: (int) $unit->order_detail_id,
            productId: $unit->product_id === null ? null : (int) $unit->product_id,
            variantKey: (string) ($variants[$unit->order_detail_id] ?? ''),
            units: $unit->quantity,
            sku: $unit->sku,
        ))->all();
    }

    public function leavesFrom(ProviderFulfillment $parcel): ?string
    {
        return OtoSchema::ready() ? OtoParcel::where('provider_fulfillment_id', $parcel->id)->value('pickup_location_code') : null;
    }

    public function placesOf(string $accountKey): array
    {
        return OtoSchema::ready() ? OtoPickupPlace::where('oto_account_id', $accountKey)->whereNull('missing_since')->orderBy('title')->pluck('title', 'code')->all() : [];
    }

    public function parcelsComingBackAs(string $accountKey, array $names): array
    {
        return OtoSchema::ready()
            ? OtoReturn::where('oto_account_id', $accountKey)->whereIn('return_reference', $names)->pluck('provider_fulfillment_id')->map(intval(...))->unique()->values()->all()
            : [];
    }
}
