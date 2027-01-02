<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\OperationMode;
use App\Enums\Geography\PlaceService;
use App\Models\DirectParcel;
use App\Services\Fulfillment\Providers\Direct\DirectParcels;
use App\Services\Fulfillment\Providers\Direct\DirectPlan;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Direct\PlansForACarrier;
use App\Services\Fulfillment\Providers\Oto\OtoOrderBody;

/** Whether an account of Aramex takes a parcel, by which road, to which of its places, and what it asks for it. */
class AramexPlanner extends PlansForACarrier
{
    public function __construct(
        DirectParcels $book,
        private readonly AramexPlaces $places,
        private readonly AramexRates $rates,
        private readonly AramexShipment $shipment,
    ) {
        parent::__construct($book);
    }

    /** @return array<string, mixed> what Aramex says of goods that come back from the customer to a place of the shop @throws DirectRefusal */
    public function factsOfAReturn(DirectPlan $plan): array
    {
        return $this->ask($plan) + $plan->columns();
    }

    /** @return array<string, mixed> */
    protected function columnsOf(DirectPlan $plan): array
    {
        $account = new AramexAccount($plan->account);
        $cash = $plan->money->codAmount;
        $this->refuseWhatIsShut($account, $plan, $cash);

        $place = $account->place($plan->placeCode) ?? throw DirectRefusal::because('direct_this_place_is_not_used');
        if (filter_var($place['packed_by_another'] ?? false, FILTER_VALIDATE_BOOLEAN) && !filter_var($place['accepts_our_waybill'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw DirectRefusal::because('direct_this_place_makes_its_own_waybill');
        }
        $ours = strtoupper((string) ($place['country'] ?? ''));
        [$from, $to] = $plan->isReturn ? [$plan->country, $ours] : [$ours, $plan->country];
        if ($ours === '' || !$account->road($from, $to)->isOpen) {
            throw DirectRefusal::because('direct_this_road_is_closed', "{$from} > {$to}");
        }
        if ($from !== $to && $cash > 0) {
            throw DirectRefusal::because('direct_no_cash_across_a_border');
        }
        if ($cash > 0 && !$account->road($from, $to)->takesCash) {
            throw DirectRefusal::because('direct_cash_is_closed');
        }
        $plan->isReturn || $account->mustBeInRole(CarrierRole::ofDelivery($from, $to));
        if ($from !== $to && ($plan->box->customsValue ?? 0) <= 0) {
            throw DirectRefusal::because('direct_customs_facts_are_missing');
        }
        $customer = $this->places->of($account, OtoOrderBody::addressOf($plan->order), $plan->country) ?? throw DirectRefusal::because('direct_city_is_not_linked');

        $columns = [
            'channel' => DirectParcel::DIRECT, 'carrier' => AramexAccount::CODE, 'environment' => $account->environment(), 'account_entity' => $account->entity(), 'account_country' => $account->country(),
            'service' => $account->term('product_group'), 'service_kind' => $plan->isReturn ? $account->term('return_product_type') : $account->term('product_type'),
            'origin_country' => $from, 'destination_country' => $to, 'city_word' => $customer['City'], 'state_word' => $customer['StateOrProvinceCode'] ?? null,
            'customs_value' => $from === $to ? null : $plan->box->customsValue, 'customs_currency' => $from === $to ? null : $plan->money->currency,
            'volumetric_kg' => $this->volumetric($account, $plan),
        ];

        return $columns + $this->priceOf($account, $plan, $columns, $place);
    }

    /** What the size of a parcel weighs for Aramex. By what it divides is in the agreement and not in the contract, so without it there is no figure. */
    private function volumetric(AramexAccount $account, DirectPlan $plan): ?float
    {
        $box = $plan->box;
        $divisor = (float) $account->term('volumetric_divisor');

        return $divisor > 0 && $box->lengthCm !== null && $box->widthCm !== null && $box->heightCm !== null
            ? round($box->lengthCm * $box->widthCm * $box->heightCm * max(1, $box->boxes) / $divisor, 3)
            : null;
    }

    private function refuseWhatIsShut(AramexAccount $account, DirectPlan $plan, float $cash): void
    {
        $account->mustTakeBookings();
        if ($account->modeOf($plan->isReturn ? CarrierOperation::BookReturn : CarrierOperation::BookParcel) === OperationMode::Closed) {
            throw DirectRefusal::because('direct_this_ability_is_closed');
        }
        if ($plan->isReturn) {
            $account->mustBeInRole(CarrierRole::Returning);
        }
        if ($cash > 0 && !$account->isInRole(CarrierRole::CashAtTheDoor)) {
            throw DirectRefusal::because('direct_cash_is_closed');
        }
        $missing = $account->missingForAShipment(withCash: $cash > 0, isMeasured: $plan->box->lengthCm !== null);
        if ($plan->isReturn && $account->term('return_product_type') === null) {
            $missing[] = 'return_product_type';
        }
        if ($missing !== []) {
            throw DirectRefusal::because('direct_account_is_not_complete', implode(', ', $missing));
        }
    }

    /** @param array<string, mixed> $columns @param array<string, mixed> $place @return array<string, mixed> nothing where prices are not asked */
    private function priceOf(AramexAccount $account, DirectPlan $plan, array $columns, array $place): array
    {
        $box = $plan->box;
        $parcel = new DirectParcel($columns + [
            'direction' => $plan->isReturn ? DirectParcel::RETURN : DirectParcel::DELIVERY, 'weight_kg' => $plan->weightKg, 'boxes' => max(1, $box->boxes),
            'length_cm' => $box->lengthCm, 'width_cm' => $box->widthCm, 'height_cm' => $box->heightCm,
        ]);
        $ours = AramexShipment::addressOfAPlace($place);
        $theirs = $this->shipment->addressOfTheCustomer($plan->order, $parcel);
        if ($this->places->serviceAt($account, $theirs) === PlaceService::NotServed) {
            throw DirectRefusal::because('direct_carrier_does_not_come_there');
        }
        if (!$account->lets(CarrierOperation::ReadPrices)) {
            return [];
        }
        $cash = $plan->money->codAmount;
        $details = $this->shipment->details($account, $parcel, $cash > 0 ? ['amount' => $cash, 'currency' => $plan->money->currency] : null, '');
        [$from, $to] = $plan->isReturn ? [$theirs, $ours] : [$ours, $theirs];

        return $this->rates->of($account, $from, $to, $details, $plan->money->currency) ?? throw DirectRefusal::because('direct_carrier_gives_no_price');
    }
}
