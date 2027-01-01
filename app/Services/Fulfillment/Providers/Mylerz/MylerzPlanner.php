<?php

namespace App\Services\Fulfillment\Providers\Mylerz;

use App\Models\DirectParcel;
use App\Services\Address\AddressSnapshot;
use App\Services\Fulfillment\Providers\Direct\DirectPlan;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Direct\PlansForACarrier;
use App\Services\Fulfillment\Providers\Oto\OtoOrderBody;
use App\Services\Fulfillment\Support\ProviderConfig;

/**
 * Whether a parcel may be written in the file for Mylerz. The place is the one of the customer's own address in our words: which words the company uses for its
 * governorates and areas is not known here, and nothing is put in their place. No price is shown, since none was given.
 */
class MylerzPlanner implements PlansForACarrier
{
    public function account(string $country): ProviderConfig
    {
        $account = MylerzAccount::ofCountry($country)->config;

        return $account->accountId === null ? throw DirectRefusal::because('provider_account_missing') : $account;
    }

    /** @return array<string, mixed> */
    public function columnsOf(DirectPlan $plan): array
    {
        $account = new MylerzAccount($plan->account);
        if ($plan->isReturn()) {
            throw DirectRefusal::because('mylerz_returns_wait_for_the_contract');
        }
        if (!$account->isOpen(MylerzSwitch::FileForReview)) {
            throw DirectRefusal::because('direct_this_ability_is_closed');
        }
        if ($plan->money->codAmount > 0 && !$account->isOpen(MylerzSwitch::Collecting)) {
            throw DirectRefusal::because('direct_cash_is_closed');
        }
        $place = $account->place($plan->request->placeCode) ?? throw DirectRefusal::because('direct_this_place_is_not_used');
        $from = strtoupper((string) ($place['country'] ?? ''));
        if ($from === '' || !$account->opensTheRoad($from, $plan->country)) {
            throw DirectRefusal::because('direct_this_road_is_closed', "{$from} > {$plan->country}");
        }
        $address = OtoOrderBody::addressOf($plan->request->order);
        $city = trim((string) (AddressSnapshot::cityName($address) ?? $address['city'] ?? ''));

        return [
            'channel' => DirectParcel::BY_HAND, 'carrier' => MylerzAccount::CODE, 'environment' => 'by_hand', 'origin_country' => $from, 'destination_country' => $plan->country,
            'city_word' => $city === '' ? throw DirectRefusal::because('hold_address_incomplete') : mb_substr($city, 0, 160),
            'state_word' => mb_substr((string) AddressSnapshot::regionName($address), 0, 160) ?: null,
        ];
    }
}
