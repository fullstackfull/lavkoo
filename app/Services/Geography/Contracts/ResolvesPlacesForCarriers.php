<?php

namespace App\Services\Geography\Contracts;

use App\Services\Geography\Data\CarrierPlace;
use App\Services\Geography\Data\CarrierScope;

/** Turns a place of ours into what a carrier calls it, out of links kept here. It calls no carrier, guesses nothing and chooses no nearest place. */
interface ResolvesPlacesForCarriers
{
    /**
     * @param int $placeId the number the links stand on: a city of `address_cities`, or a region as `PlacesToLink::numberOfRegion()` gives it. A number of
     *     `geo_places` is another kind, would be read as some other city, and is never handed over here
     */
    public function resolve(CarrierScope $scope, int $placeId): CarrierPlace;
}
