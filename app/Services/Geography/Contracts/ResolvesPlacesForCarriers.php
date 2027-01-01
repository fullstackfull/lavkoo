<?php

namespace App\Services\Geography\Contracts;

use App\Services\Geography\Data\CarrierPlace;
use App\Services\Geography\Data\CarrierScope;

/** Turns a place of ours into what a carrier calls it, out of links kept here. It calls no carrier, guesses nothing and chooses no nearest place. */
interface ResolvesPlacesForCarriers
{
    public function resolve(CarrierScope $scope, int $placeId): CarrierPlace;
}
