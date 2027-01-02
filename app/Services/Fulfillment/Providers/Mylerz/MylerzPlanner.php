<?php

namespace App\Services\Fulfillment\Providers\Mylerz;

use App\Enums\Fulfillment\CarrierRole;
use App\Models\DirectParcel;
use App\Services\Address\AddressSnapshot;
use App\Services\Fulfillment\Providers\Direct\DirectPlan;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Direct\PlansForACarrier;
use App\Services\Fulfillment\Providers\Oto\OtoOrderBody;

/**
 * Whether a parcel may be written in the file for Mylerz. The place is the one of the customer's own address in our words: which words the company uses for its
 * governorates and areas is not known here, and nothing is put in their place. No price is shown, since none was given.
 */
class MylerzPlanner extends PlansForACarrier
{
    /** @return array<string, mixed> */
    protected function columnsOf(DirectPlan $plan): array
    {
        $account = new MylerzAccount($plan->account);
        if ($plan->isReturn) {
            throw DirectRefusal::because('mylerz_returns_wait_for_the_contract');
        }
        $account->mustTakeBookings();
        if (!$account->writesAFileForReview()) {
            throw DirectRefusal::because('direct_this_ability_is_closed');
        }
        if ($plan->money->codAmount > 0 && !$account->isInRole(CarrierRole::CashAtTheDoor)) {
            throw DirectRefusal::because('direct_cash_is_closed');
        }
        $place = $account->place($plan->placeCode) ?? throw DirectRefusal::because('direct_this_place_is_not_used');
        $from = strtoupper((string) ($place['country'] ?? ''));
        $road = $account->road($from, $plan->country);
        if ($from !== $plan->country || !$road->isOpen) {
            throw DirectRefusal::because('direct_this_road_is_closed', "{$from} > {$plan->country}");
        }
        if ($plan->money->codAmount > 0 && !$road->takesCash) {
            throw DirectRefusal::because('direct_cash_is_closed');
        }
        $account->mustBeInRole(CarrierRole::DeliveryInside);
        $address = OtoOrderBody::addressOf($plan->order);
        $city = trim((string) (AddressSnapshot::cityName($address) ?? $address['city'] ?? ''));

        return [
            'channel' => DirectParcel::BY_HAND, 'carrier' => MylerzAccount::CODE, 'environment' => 'by_hand', 'origin_country' => $from, 'destination_country' => $plan->country,
            'city_word' => $city === '' ? throw DirectRefusal::because('hold_address_incomplete') : mb_substr($city, 0, 160),
            'state_word' => mb_substr((string) AddressSnapshot::regionName($address), 0, 160) ?: null,
        ];
    }
}
