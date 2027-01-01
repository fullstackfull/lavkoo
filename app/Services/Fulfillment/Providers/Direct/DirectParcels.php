<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Models\CarrierParcel;
use App\Models\CarrierParcelStep;
use App\Models\DirectParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Data\MoneyAssessment;
use App\Services\Fulfillment\OwnGoods\BoxOfAParcel;
use App\Services\Fulfillment\OwnGoods\FactsOfAParcel;
use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Collection;

/**
 * What a carrier without a platform between has to know of a parcel, kept beside the shared book: its words for the place, the measures, its waybill and how
 * far the booking is. The goods, the money and the decision are in {@see \App\Services\Fulfillment\OwnGoods\ParcelsOfOwnGoods}, which makes every parcel.
 */
class DirectParcels
{
    /** Written with the first parcel, so that a shop without one is never asked about any. */
    private const USED = 'direct_carriers_were_used';

    public function __construct(private readonly BusinessSettingRepositoryInterface $settings)
    {
    }

    public static function wereEverMade(): bool
    {
        return (int) getWebConfig(name: self::USED) === 1;
    }

    /**
     * @param Collection<int, object> $lines
     * @param array<int, int> $units by order line
     *
     * @throws DirectRefusal
     */
    public function planned(Order $order, ProviderConfig $account, string $placeCode, BoxOfAParcel $box, Collection $lines, array $units, MoneyAssessment $money, bool $isReturn = false): DirectPlan
    {
        if (!DirectSchema::ready()) {
            throw DirectRefusal::because('hold_provider_not_ready');
        }

        return new DirectPlan(
            order: $order,
            account: $account,
            placeCode: $placeCode,
            box: $box,
            money: $money,
            weightKg: $box->weightKg ?? self::weightOf($lines, $units),
            country: DestinationCountry::deliveryOf($order->id) ?? throw DirectRefusal::because('hold_address_incomplete'),
            isReturn: $isReturn,
        );
    }

    public function keep(ProviderFulfillment $shipment, FactsOfAParcel $facts): DirectParcel
    {
        $parcel = CarrierParcel::where('provider_fulfillment_id', $shipment->id)->firstOrFail();

        return $this->write(['provider_fulfillment_id' => $shipment->id], $facts->columns + [
            'order_id' => $shipment->order_id, 'direction' => DirectParcel::DELIVERY, 'provider' => $parcel->provider, 'account_id' => (int) $parcel->account_key, 'reference' => $parcel->booking_reference,
            'price' => null, 'price_to_review' => null,
        ]);
    }

    /** @param array<string, mixed> $columns */
    public function keepReturn(CarrierParcelStep $step, ProviderFulfillment $sent, array $columns): DirectParcel
    {
        $parcel = CarrierParcel::where('provider_fulfillment_id', $sent->id)->firstOrFail();

        return $this->write(['carrier_parcel_step_id' => $step->id], $columns + [
            'order_id' => $sent->order_id, 'direction' => DirectParcel::RETURN, 'provider' => $parcel->provider, 'account_id' => (int) $parcel->account_key,
            'reference' => $parcel->booking_reference . '-R' . $step->id,
        ]);
    }

    public function boxOf(?DirectParcel $parcel): BoxOfAParcel
    {
        return $parcel === null ? new BoxOfAParcel() : new BoxOfAParcel(
            weightKg: $parcel->weight_kg, lengthCm: $parcel->length_cm, widthCm: $parcel->width_cm, heightCm: $parcel->height_cm, boxes: $parcel->boxes, customsValue: $parcel->customs_value,
        );
    }

    /** @param array<string, mixed> $columns */
    private function write(array $of, array $columns): DirectParcel
    {
        $parcel = DirectParcel::updateOrCreate($of, $columns);
        if (!self::wereEverMade()) {
            $this->settings->updateOrInsert(type: self::USED, value: 1);
        }

        return $parcel->refresh();
    }

    /** @param array<int, int> $units */
    private static function weightOf(Collection $lines, array $units): float
    {
        $grams = 0;
        foreach ($units as $lineId => $quantity) {
            $grams += ($lines[$lineId]->weight_grams ?? 0) > 0 ? $lines[$lineId]->weight_grams * $quantity : throw DirectRefusal::because('direct_weight_is_not_known', $lines[$lineId]->title);
        }

        return round($grams / 1000, 3);
    }
}
