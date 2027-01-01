<?php

namespace App\Services\Fulfillment\Decision;

use App\Enums\Address\CarrierPlaceNeed;
use App\Enums\Geography\PlaceService;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Geography\Address\DeliveryCoverage;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Geography\Data\PlaceAsked;

/** Whether this account's own service goes to the place of a parcel, out of the links kept here. Another account's list is never read for it. */
final readonly class PlaceOfAParcel
{
    public function __construct(private ResolvesPlacesForCarriers $places, private DeliveryCoverage $coverage)
    {
    }

    public function whyNotThere(StandingOfAnAccount $standing, ?string $service, ParcelAsked $parcel): ?Reason
    {
        [$from, $to] = [(string) $parcel->from, (string) $parcel->to->country];
        $provider = $standing->account->provider;
        if ($standing->stoodBefore && $standing->road($from, $to, $service)->isAsBefore) {
            $place = new PlaceAsked(cityId: $parcel->to->cityId);

            return DeliveryCoverage::isOn() ? $this->reason($standing, $this->coverage->answer(carrier: $provider, source: $from, destination: $to, place: $place)) : null;
        }

        $answer = match (CarrierPlaceNeed::of($provider)) {
            CarrierPlaceNeed::Country => PlaceService::Served,
            CarrierPlaceNeed::WrittenCity => $parcel->to->cityId === null ? PlaceService::Unknown : PlaceService::Served,
            CarrierPlaceNeed::LinkedPlace => $parcel->to->cityId === null ? PlaceService::Unknown : $this->places->resolve(
                scope: new CarrierScope(
                    carrier: $provider, accountId: $standing->account->id, environment: $standing->row?->environment->value ?? (string) $standing->config?->get('environment', 'live'),
                    country: $to, service: $service, originCountry: $from,
                ),
                placeId: $parcel->to->cityId,
            )->service,
        };

        return $parcel->to->cityId === null && $answer === PlaceService::Unknown
            ? new Reason(key: 'the_city_of_the_address_is_not_known', with: ['account' => $standing->name()], repairKey: 'complete_the_address')
            : $this->reason($standing, $answer);
    }

    private function reason(StandingOfAnAccount $standing, PlaceService $answer): ?Reason
    {
        return match ($answer) {
            PlaceService::Served => null,
            PlaceService::NotServed => new Reason(key: 'this_account_does_not_go_to_this_place', with: ['account' => $standing->name()], repairKey: 'choose_another_company_for_this_place'),
            PlaceService::NeedsLink => new Reason(key: 'this_place_is_not_linked_to_the_list_of_this_account', with: ['account' => $standing->name()], repairKey: 'link_the_place'),
            PlaceService::Unknown => new Reason(key: 'nobody_knows_whether_this_account_goes_to_this_place', with: ['account' => $standing->name()], repairKey: 'read_the_places_of_the_account'),
        };
    }
}
