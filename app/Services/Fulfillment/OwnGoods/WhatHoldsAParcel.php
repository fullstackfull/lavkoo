<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\HoldReason;
use App\Models\CarrierParcel;
use App\Models\CarrierParcelUnit;
use App\Models\CarrierPlace;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Stock\StopsTheSale;
use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Fulfillment\Support\ProviderConfig;

/** Asked when a parcel of the shop's own goods is about to be booked: is it still what was decided, and may these goods travel so? */
class WhatHoldsAParcel
{
    public function __construct(private readonly UnitsOfAnOrder $units, private readonly TransportClearance $clearance, private readonly StopsTheSale $stock)
    {
    }

    /** @return array{0: string, 1: ?string}|null the reason of {@see HoldReason} and its detail */
    public function before(ProviderFulfillment $shipment, Order $order, ProviderConfig $account): ?array
    {
        if (!ParcelsOfOwnGoods::isFor($shipment->provider) || !CarrierParcelSchema::ready()) {
            return null;
        }
        $parcel = CarrierParcel::where('provider_fulfillment_id', $shipment->id)->first();
        if ($parcel === null) {
            return null;
        }
        if (!hash_equals($parcel->address_seal, AddressSeal::of($order))) {
            return [HoldReason::DECISION_IS_OF_ANOTHER_ADDRESS, null];
        }

        $place = $parcel->leaves_from === null ? null : CarrierPlace::query()->ofAccount($parcel->provider, $parcel->account_key)->where('place_code', $parcel->leaves_from)->first();
        $units = $this->units->of($shipment);
        if ($place !== null && $units->contains(fn (CarrierParcelUnit $unit): bool => $this->stock->isTooOldAt($place, (int) $unit->product_id, $unit->variant_key))) {
            return [HoldReason::STOCK_TOO_OLD, $place->name];
        }

        $inIt = $units->pluck('order_detail_id')->all();
        $categories = $this->units->linesOf($order)->only($inIt)->pluck('category_ids')->flatten()->unique()->values()->all();
        $notCleared = $this->clearance->missing($parcel->provider, $parcel->account_key, $parcel->service, self::roadOf($order, $account), $categories);

        return $notCleared === [] ? null : [HoldReason::GOODS_NOT_CLEARED, implode(', ', array_map(static fn (string $kind): string => translate('goods_kind_' . $kind), $notCleared))];
    }

    private static function roadOf(Order $order, ProviderConfig $account): string
    {
        $from = $account->country !== '' ? $account->country : (string) DestinationCountry::ofOrder($order->id);
        $to = (string) (DestinationCountry::deliveryOf($order->id) ?? $from);

        return $from === '' || $to === '' ? '' : $from . ':' . $to;
    }
}
