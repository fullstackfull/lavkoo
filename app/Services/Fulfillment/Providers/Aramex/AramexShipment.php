<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Models\DirectParcel;
use App\Models\DirectParcelUnit;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Address\AddressSnapshot;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Oto\OtoOrderBody;
use App\Services\Fulfillment\Support\AppTime;

/**
 * A parcel in the words of the Shipping contract of Aramex, in their order (read 2027-01-01).
 *
 * Every value the contract leaves to an agreement is the account's: the groups and types of service, the payment, the units, the kind of contact, the code of
 * the service for cash. None of them is filled in here.
 */
class AramexShipment
{
    /** @return array<string, mixed> `Shipment` of the contract */
    public function of(AramexAccount $account, DirectParcel $parcel): array
    {
        $order = Order::findOrFail($parcel->order_id);
        $place = $account->place($parcel->place_code) ?? throw DirectRefusal::because('direct_this_place_is_not_used');
        $shop = $this->party($account, $parcel->reference, self::addressOfAPlace($place), $this->contactOfAPlace($account, $place), isOfTheAccount: true);
        $customer = $this->party($account, (string) $parcel->order_id, $this->addressOfTheCustomer($order, $parcel), $this->contactOfTheCustomer($account, $order, $parcel), isOfTheAccount: false);
        $now = AppTime::local(now())->format('Y-m-d\TH:i:s');

        return [
            'Reference1' => $parcel->reference,
            'Reference2' => (string) $parcel->order_id,
            'Shipper' => $parcel->isReturn() ? $customer : $shop,
            'Consignee' => $parcel->isReturn() ? $shop : $customer,
            'ShippingDateTime' => $now,
            'DueDate' => $now,
            'Details' => $this->details($account, $parcel, $this->cashOf($parcel), $this->contentOf($parcel)),
            ...($parcel->waybill_number === null ? [] : ['Number' => $parcel->waybill_number]),
        ];
    }

    /**
     * @param array{amount: float, currency: string}|null $cash
     * @return array<string, mixed> `ShipmentDetails` of the contract
     */
    public function details(AramexAccount $account, DirectParcel $parcel, ?array $cash, string $content): array
    {
        $isSized = $parcel->length_cm !== null && $parcel->width_cm !== null && $parcel->height_cm !== null;

        return [
            'Dimensions' => $isSized ? ['Length' => $parcel->length_cm, 'Width' => $parcel->width_cm, 'Height' => $parcel->height_cm, 'Unit' => $account->term('length_unit')] : null,
            'ActualWeight' => ['Unit' => $account->term('weight_unit'), 'Value' => $parcel->weight_kg],
            // Aramex weighs and measures it itself. What it charges by is its to say and is read from its answers.
            'ChargeableWeight' => null,
            'DescriptionOfGoods' => $content,
            'GoodsOriginCountry' => $parcel->origin_country,
            'NumberOfPieces' => $parcel->boxes,
            'ProductGroup' => $parcel->service,
            'ProductType' => $parcel->service_kind,
            'PaymentType' => $account->term('payment_type'),
            'PaymentOptions' => $account->term('payment_options'),
            ...($parcel->customs_value === null ? [] : ['CustomsValueAmount' => ['CurrencyCode' => $parcel->customs_currency, 'Value' => $parcel->customs_value]]),
            ...($cash === null ? [] : ['CashOnDeliveryAmount' => ['CurrencyCode' => $cash['currency'], 'Value' => $cash['amount']], 'Services' => $account->term('cash_service_code')]),
        ];
    }

    /** @return array<string, mixed> `Address` of the contract */
    public static function addressOfAPlace(array $place): array
    {
        return self::address(
            lines: [(string) ($place['line1'] ?? ''), (string) ($place['line2'] ?? '')],
            city: (string) ($place['city'] ?? ''),
            state: ($place['state'] ?? '') ?: null,
            postCode: ($place['post_code'] ?? '') ?: null,
            country: strtoupper((string) ($place['country'] ?? '')),
        );
    }

    /** @return array<string, mixed> */
    public function addressOfTheCustomer(Order $order, DirectParcel $parcel): array
    {
        $address = OtoOrderBody::addressOf($order);

        return self::address(
            lines: [AddressSnapshot::streetLine($address), (string) AddressSnapshot::district($address)],
            city: $parcel->city_word,
            state: $parcel->state_word,
            postCode: AddressSnapshot::zip($address),
            country: $parcel->isReturn() ? $parcel->origin_country : $parcel->destination_country,
        );
    }

    /** @return array<string, mixed> `Contact` of the contract */
    public function contactOfAPlace(AramexAccount $account, array $place): array
    {
        return $this->contact($account, (string) ($place['contact'] ?? ''), (string) ($place['company'] ?? ''), (string) ($place['phone'] ?? ''), ($place['email'] ?? '') ?: null);
    }

    /** @return array<string, mixed> */
    private function contactOfTheCustomer(AramexAccount $account, Order $order, DirectParcel $parcel): array
    {
        $country = $parcel->isReturn() ? $parcel->origin_country : $parcel->destination_country;
        $name = AddressSnapshot::plain(OtoOrderBody::addressOf($order), 'contact_person_name');

        return $this->contact($account, $name, $name, (string) OtoOrderBody::mobileOf($order, $country), null);
    }

    private function contact(AramexAccount $account, string $name, string $company, string $phone, ?string $email): array
    {
        return [
            'PersonName' => $name,
            'CompanyName' => $company === '' ? $name : $company,
            'PhoneNumber1' => $phone,
            'PhoneNumber2' => null,
            'CellPhone' => $phone,
            ...($email === null ? [] : ['EmailAddress' => $email]),
            'Type' => $account->term('contact_type'),
        ];
    }

    private function party(AramexAccount $account, string $reference, array $address, array $contact, bool $isOfTheAccount): array
    {
        return ['Reference1' => $reference, ...($isOfTheAccount ? ['AccountNumber' => $account->config->string('account_number')] : []), 'PartyAddress' => $address, 'Contact' => $contact];
    }

    /** @param array{0: string, 1: string} $lines */
    private static function address(array $lines, string $city, ?string $state, ?string $postCode, string $country): array
    {
        return array_filter([
            'Line1' => $lines[0], 'Line2' => $lines[1], 'City' => $city, 'StateOrProvinceCode' => $state, 'PostCode' => $postCode, 'CountryCode' => $country,
        ], static fn (?string $value): bool => $value !== null && $value !== '');
    }

    /** @return array{amount: float, currency: string}|null */
    private function cashOf(DirectParcel $parcel): ?array
    {
        $shipment = $parcel->provider_fulfillment_id === null ? null : ProviderFulfillment::find($parcel->provider_fulfillment_id);
        $cash = $shipment === null ? 0.0 : round((float) $shipment->cod_amount, $shipment->money_decimals);

        return $cash > 0 ? ['amount' => $cash, 'currency' => (string) $shipment->currency] : null;
    }

    private function contentOf(DirectParcel $parcel): string
    {
        return mb_substr($parcel->units->map(static fn (DirectParcelUnit $unit): string => $unit->quantity . ' x ' . $unit->title)->implode(', '), 0, 200);
    }
}
