<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Models\Order;
use App\Models\OtoParcel;
use App\Models\OtoParcelUnit;
use App\Models\ProviderFulfillment;
use App\Services\Address\AddressSnapshot;
use App\Services\Fulfillment\Support\MarketPhone;
use Illuminate\Support\Collection;

/** One parcel written as an order of OTO: field by field after docs.tryoto.com/api-reference, Create Order, read 2027-01-01. */
class OtoOrderBody
{
    public function __construct(private readonly OtoCheckout $checkout)
    {
    }

    /**
     * @param Collection<int, OtoParcelUnit> $units
     * @return array<string, mixed>
     */
    public function of(ProviderFulfillment $shipment, OtoParcel $parcel, Collection $units, Order $order): array
    {
        $decimals = $shipment->money_decimals;
        $cash = round((float) $shipment->cod_amount, $decimals);

        return self::filled([
            'orderId' => $parcel->order_number,
            'ref1' => substr((string) $shipment->idempotency_key, 0, 32),
            'pickupLocationCode' => $parcel->pickup_location_code,
            'payment_method' => $cash > 0 ? 'cod' : 'paid',
            'amount' => round((float) $shipment->total_amount, $decimals),
            'amount_due' => $cash,
            'currency' => $shipment->currency,
            'orderDate' => $order->created_at?->format('d/m/Y H:i'),
            'packageCount' => $parcel->boxes,
            'packageWeight' => $parcel->weight_kg,
            'boxLength' => $parcel->length_cm,
            'boxWidth' => $parcel->width_cm,
            'boxHeight' => $parcel->height_cm,
            'customer' => $this->receiver($order, $parcel),
            'items' => $units->map(static fn (OtoParcelUnit $unit): array => self::filled([
                'productId' => $unit->product_id,
                'name' => $unit->title,
                'sku' => self::skuOf($unit, $units),
                'quantity' => $unit->quantity,
                'price' => round($unit->line_total / max(1, $unit->quantity), $decimals),
                'rowTotal' => round($unit->line_total, $decimals),
                'currency' => $shipment->currency,
                'hsCode' => $unit->hs_code,
                'itemOrigin' => $unit->origin_country,
            ]))->values()->all(),
        ]) + $this->preferredTime($parcel) + ($parcel->crossesABorder() ? self::filled([
            'customsValue' => $parcel->customs_value,
            'customsCurrency' => $parcel->customs_currency,
            'item_description' => $parcel->customs_description,
        ]) : []);
    }

    /** The hours the customer would like, as long as their day is not over. A parcel sent in place of another is not waited for at the old time. @return array<string, string> */
    private function preferredTime(OtoParcel $parcel): array
    {
        $choice = $parcel->replaces_fulfillment_id === null ? $this->checkout->ofOrder((int) $parcel->order_id) : null;

        return $choice?->slot_day === null || $choice->slot_day->lt(today()) ? [] : [
            'deliverySlotDate' => $choice->slot_day->format('d/m/Y'), 'deliverySlotFrom' => $choice->slot_from, 'deliverySlotTo' => $choice->slot_to,
        ];
    }

    /** OTO takes goods back by their `sku`, so two lines of one parcel may not share one. */
    public static function skuOf(OtoParcelUnit $unit, Collection $units): string
    {
        return $units->where('sku', $unit->sku)->count() > 1 ? $unit->sku . '-' . $unit->order_detail_id : $unit->sku;
    }

    /** @return array<string, mixed> */
    public static function addressOf(Order $order): array
    {
        $raw = $order->shipping_address_data;

        return is_object($raw) ? (array) $raw : (is_array($raw) ? $raw : []);
    }

    /** The number with the code of the country the parcel goes to, or null where it is not a number of that country. */
    public static function mobileOf(Order $order, string $country): ?string
    {
        $national = MarketPhone::nationalNumberFor($country, AddressSnapshot::plain(self::addressOf($order), 'phone'));

        return $national === null ? null : ltrim(MarketPhone::internationalForm($country, $national), '0');
    }

    /** @return array<string, mixed> the customer as the address of the order names them, with the city in OTO's own word */
    private function receiver(Order $order, OtoParcel $parcel): array
    {
        $address = self::addressOf($order);
        $latitude = AddressSnapshot::value($address, 'latitude');
        $longitude = AddressSnapshot::value($address, 'longitude');
        $isPlaced = is_numeric($latitude) && is_numeric($longitude) && ((float) $latitude !== 0.0 || (float) $longitude !== 0.0);

        return self::filled([
            'name' => AddressSnapshot::plain($address, 'contact_person_name'),
            'mobile' => self::mobileOf($order, $parcel->destination_country),
            'address' => AddressSnapshot::streetLine($address),
            'district' => AddressSnapshot::district($address),
            'city' => $parcel->destination_city_word,
            'state' => $parcel->destination_state_word,
            'country' => $parcel->destination_country,
            'postcode' => AddressSnapshot::zip($address),
            'shortAddressCode' => AddressSnapshot::nationalAddress($address),
            'lat' => $isPlaced ? (string) $latitude : null,
            'lon' => $isPlaced ? (string) $longitude : null,
        ]);
    }

    /** @param array<string, mixed> $fields @return array<string, mixed> */
    private static function filled(array $fields): array
    {
        return array_filter($fields, static fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
