<?php

namespace App\Services\Geography\Address;

use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Geography\PlaceService;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Services\Fulfillment\ProviderCityMappingService;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Data\CarrierPlace;
use App\Services\Geography\Data\CarrierScope;

/**
 * The stand-in of the part "Matching": the answer read from the links that stand today, which know one list per carrier. An approved link is served; a place
 * without one needs a person, because a name that was not found is not a city the carrier refuses.
 */
class CarrierPlacesOfTheStandingLinks implements ResolvesPlacesForCarriers
{
    public function __construct(private readonly ProviderCityMappingService $links)
    {
    }

    public function resolve(CarrierScope $scope, int $placeId): CarrierPlace
    {
        if (!$this->links->available() || !ProviderCity::query()->where('provider', $scope->carrier)->exists()) {
            return new CarrierPlace(service: PlaceService::Unknown, reason: 'no_list_of_this_carrier');
        }

        $link = $this->links->approvedFor(provider: $scope->carrier, cityId: $placeId);
        if ($link === null) {
            $waits = ProviderCityMapping::query()->where('provider', $scope->carrier)->where('address_city_id', $placeId)->where('status', MappingStatus::Pending->value)->exists();

            return new CarrierPlace(service: PlaceService::NeedsLink, reason: $waits ? 'waits_for_a_person' : 'not_linked');
        }

        $isGone = ProviderCity::query()->where('provider', $scope->carrier)->where('external_id', $link->external_city_id)->whereNotNull('missing_since')->exists();

        return $isGone
            ? new CarrierPlace(service: PlaceService::NotServed, linkId: (int) $link->id, reason: 'the_carrier_took_it_off_its_list')
            : new CarrierPlace(service: PlaceService::Served, fields: ['city_id' => (string) $link->external_city_id], linkId: (int) $link->id);
    }
}
