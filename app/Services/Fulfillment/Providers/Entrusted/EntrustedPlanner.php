<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Models\CarrierParcel;
use App\Models\CarrierParcelUnit;
use App\Models\EntrustedParcel;
use App\Models\EntrustedParcelUnit;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Contracts\KnowsMoreOfItsParcels;
use App\Services\Fulfillment\Data\MoneyAssessment;
use App\Services\Fulfillment\OwnGoods\AddressSeal;
use App\Services\Fulfillment\OwnGoods\BoxOfAParcel;
use App\Services\Fulfillment\OwnGoods\FactsOfAParcel;
use App\Services\Fulfillment\OwnGoods\ParcelPlan;
use App\Services\Fulfillment\Providers\Oto\OtoOrderBody;
use App\Services\Fulfillment\Providers\Oto\OtoOrderGuard;
use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Storefront\HomeCountry;
use Illuminate\Support\Collection;

/**
 * Whether Bosta or Flextock takes a parcel, under which of its services, to which of its places, and by which of its codes the goods go. Everything is judged
 * from what is kept here: the company is asked nothing by it. The goods, the money and the decision are in
 * {@see \App\Services\Fulfillment\OwnGoods\ParcelsOfOwnGoods}, which makes every parcel.
 */
class EntrustedPlanner implements KnowsMoreOfItsParcels
{
    /** What only these companies ask of a parcel, as the names of {@see BoxOfAParcel::$wishes}. */
    public const PLACE = 'place_identity';
    public const SIZE = 'size_word';
    public const MAY_BE_OPENED = 'may_be_opened';
    public const NOTE = 'courier_note';
    /** Only where the contract says that the shop sends its own courier for goods that stand with the company. */
    public const OWN_COURIER = 'own_courier_code';
    public const OWN_WAYBILL = 'own_waybill';
    /** The number a parcel has that was booked there by other means: it is followed, and never booked. */
    public const FOLLOWED = 'followed_number';

    private const AS_WISHED = [self::SIZE, self::MAY_BE_OPENED, self::NOTE, self::OWN_COURIER, self::OWN_WAYBILL];
    private const OF_A_WAREHOUSE = [CarrierRole::Storage, CarrierRole::Reserving, CarrierRole::Packing];
    private const LENGTH_OF_A_NOTE = 255;
    private const LENGTH_OF_A_MARK = 6;

    public function __construct(
        private readonly EntrustedCompanies $companies,
        private readonly OtoOrderGuard $guard,
        private readonly EntrustedGoods $goods,
    ) {
    }

    public function factsOf(ParcelPlan $plan, Collection $lines, array $units, MoneyAssessment $money): FactsOfAParcel
    {
        $service = $this->serviceOf($plan);
        $followed = trim((string) ($plan->box->wishes[self::FOLLOWED] ?? ''));
        $account = $this->companies->opened((int) $plan->account->accountId, $service, $followed === '' ? $service->books() : CarrierOperation::Track);
        $this->mustBeOfThisCountry($plan->order, $account, $money);
        $skus = $this->skusOf($account, $lines, $units, mayBeUnknown: $followed !== '');
        $columns = $followed === '' ? $this->columnsOf($plan, $account, $lines, $units, $skus, $money)
            : ['state' => EntrustedParcel::MADE, 'place_fields' => []] + ($this->companies->desk($account)->knowsOurNumber() ? ['our_number' => $followed] : ['remote_id' => $followed]);

        return new FactsOfAParcel(
            columns: ['parcel' => ['carrier_account_id' => $account->accountId, 'service' => $service->value] + $columns, 'skus' => array_filter($skus), 'public_key' => $account->string('public_key')],
            service: $service->value,
        );
    }

    public function keep(ProviderFulfillment $shipment, FactsOfAParcel $facts): void
    {
        ['parcel' => $columns, 'skus' => $skus, 'public_key' => $publicKey] = $facts->columns;
        $number = $columns['our_number'] ?? EntrustedParcel::ofShipment($shipment->id)?->our_number ?? self::numberOf($shipment, $publicKey);
        EntrustedParcel::updateOrCreate(['provider_fulfillment_id' => $shipment->id], ['order_id' => $shipment->order_id, 'our_number' => $number] + $columns);
        EntrustedParcelUnit::where('provider_fulfillment_id', $shipment->id)->delete();
        foreach ($skus as $lineId => $sku) {
            EntrustedParcelUnit::create(['provider_fulfillment_id' => $shipment->id, 'order_detail_id' => $lineId, 'company_sku' => $sku]);
        }
        // A statement and a message name the parcel by the number the company was given.
        CarrierParcel::where('provider_fulfillment_id', $shipment->id)->firstOrFail()->update(['booking_reference' => $number]);
    }

    public function boxOf(ProviderFulfillment $shipment): BoxOfAParcel
    {
        $parcel = EntrustedParcel::ofShipment($shipment->id);
        if ($parcel === null) {
            return new BoxOfAParcel();
        }
        // The place was found, or chosen by a person, for the address of then. For another address it is looked for anew.
        $isTheSameAddress = CarrierParcel::where('provider_fulfillment_id', $shipment->id)->value('address_seal') === AddressSeal::of(Order::findOrFail($shipment->order_id));

        return new BoxOfAParcel(
            weightKg: $parcel->weight_kg, lengthCm: $parcel->length_cm, widthCm: $parcel->width_cm, heightCm: $parcel->height_cm,
            wishes: $parcel->only(self::AS_WISHED) + [self::PLACE => $isTheSameAddress ? $parcel->place_identity : null],
        );
    }

    /** @param array<int, int> $units @param array<int, string|null> $skus @return array<string, mixed> @throws EntrustedRefusal */
    private function columnsOf(ParcelPlan $plan, ProviderConfig $account, Collection $lines, array $units, array $skus, MoneyAssessment $money): array
    {
        $box = $plan->box;
        $this->companies->mustBook($account, to: DestinationCountry::deliveryOf($plan->order->id) ?? $account->country, cash: $money->codAmount);
        $door = EntrustedAddress::of($plan->order, $account->country)->missing();
        if ($door !== null) {
            throw EntrustedRefusal::because($door);
        }
        $destination = $this->companies->places($account)->destinationOf($account, OtoOrderBody::addressOf($plan->order), $box->wishes[self::PLACE] ?? null)
            ?? throw EntrustedRefusal::because('entrusted_place_is_not_known');
        $weight = $box->weightKg ?? self::weightOf($lines, $units);
        $wishes = array_intersect_key($box->wishes, array_flip(self::AS_WISHED)) + array_fill_keys(self::AS_WISHED, null);
        $wishes[self::NOTE] = $wishes[self::NOTE] === null ? null : mb_substr(trim($wishes[self::NOTE]), 0, self::LENGTH_OF_A_NOTE);
        $columns = $wishes + [
            'leaves_from' => $plan->leavesFrom === '' ? null : $plan->leavesFrom, 'place_identity' => $destination->identity, 'place_fields' => $destination->fields,
            'weight_kg' => $weight, 'length_cm' => $box->lengthCm, 'width_cm' => $box->widthCm, 'height_cm' => $box->heightCm,
            'chargeable_kg' => EntrustedWeight::chargeable($account, $weight, $box->lengthCm, $box->widthCm, $box->heightCm),
        ];
        $this->mustBeTaken($plan, $account, $columns, $skus, $money);

        return $columns;
    }

    /** What the service could not take is said before anything is written. @param array<string, mixed> $columns @param array<int, string|null> $skus @throws EntrustedRefusal */
    private function mustBeTaken(ParcelPlan $plan, ProviderConfig $account, array $columns, array $skus, MoneyAssessment $money): void
    {
        $parcel = (new EntrustedParcel($columns))->setRelation('units', collect($skus)->map(static fn (?string $sku): CarrierParcelUnit => (new CarrierParcelUnit())->forceFill(['company_sku' => $sku]))->values());
        $refusal = $this->companies->desk($account)->refusal((new ProviderFulfillment())->forceFill($money->columns()), $parcel, $plan->order, $account);
        if ($refusal !== null) {
            throw EntrustedRefusal::because($refusal);
        }
    }

    /** The service that was decided, or the one the account has the keys of; of two, the warehouse only for work of a warehouse. @throws EntrustedRefusal */
    private function serviceOf(ParcelPlan $plan): EntrustedService
    {
        if ($plan->decision->service !== '') {
            return EntrustedService::tryFrom($plan->decision->service) ?? throw EntrustedRefusal::because('direct_this_account_has_no_such_service', $plan->decision->service);
        }
        $services = array_map(EntrustedCompanies::serviceOf(...), $this->companies->servicesIn($plan->account));
        $wanted = in_array(CarrierRole::tryFrom($plan->decision->role), self::OF_A_WAREHOUSE, true) ? EntrustedService::Fulfilment : EntrustedService::Shipping;

        return in_array($wanted, $services, true) ? $wanted : ($services[0] ?? throw EntrustedRefusal::because('entrusted_key_is_missing'));
    }

    /** @throws EntrustedRefusal */
    private function mustBeOfThisCountry(Order $order, ProviderConfig $account, MoneyAssessment $money): void
    {
        // An account is of one country. The shop of another one has an account of its own, or none.
        $market = DestinationCountry::ofOrder($order->id) ?? HomeCountry::code();
        if ($market !== $account->country || (DestinationCountry::deliveryOf($order->id) ?? $market) !== $account->country) {
            throw EntrustedRefusal::because('entrusted_account_is_of_another_country');
        }
        $refusal = $this->guard->refusal($order);
        if ($refusal !== null) {
            throw EntrustedRefusal::because($refusal);
        }
        if ($money->currency !== $account->string('currency')) {
            throw EntrustedRefusal::because('entrusted_currency_is_another');
        }
    }

    /** @param array<int, int> $units @return array<int, string|null> by order line; none for a courier, who carries a parcel and not SKUs @throws EntrustedRefusal */
    private function skusOf(ProviderConfig $account, Collection $lines, array $units, bool $mayBeUnknown): array
    {
        if (EntrustedCompanies::serviceOf($account) !== EntrustedService::Fulfilment) {
            return [];
        }
        $skus = [];
        foreach (array_keys($units) as $lineId) {
            $skus[$lineId] = $this->goods->skuOf((int) $account->accountId, $lines[$lineId]->product_id, $lines[$lineId]->variant_key);
            if ($skus[$lineId] === null && !$mayBeUnknown) {
                throw EntrustedRefusal::because('hold_mapping_missing', $lines[$lineId]->title);
            }
        }

        return $skus;
    }

    /** Seven shops count their orders each from one, and two of them may share an account: the mark keeps their numbers apart. */
    private static function numberOf(ProviderFulfillment $shipment, string $publicKey): string
    {
        return $shipment->reference . '-' . substr(hash('sha256', $publicKey . '|' . config('app.url') . '|' . $shipment->idempotency_key), 0, self::LENGTH_OF_A_MARK);
    }

    /** @param array<int, int> $units */
    private static function weightOf(Collection $lines, array $units): ?float
    {
        $grams = 0;
        foreach ($units as $lineId => $quantity) {
            if (($lines[$lineId]->weight_grams ?? 0) <= 0) {
                return null;
            }
            $grams += $lines[$lineId]->weight_grams * $quantity;
        }

        return round($grams / 1000, 3);
    }
}
