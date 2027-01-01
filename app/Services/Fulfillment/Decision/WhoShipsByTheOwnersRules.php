<?php

namespace App\Services\Fulfillment\Decision;

use App\Services\Fulfillment\Decision\Contracts\DecidesWhoShips;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\WhoShips;

/** Until the owner has written a rule every parcel goes the way it always went. */
final readonly class WhoShipsByTheOwnersRules implements DecidesWhoShips
{
    public function decide(ParcelAsked $parcel): WhoShips
    {
        return WhoShips::asBefore();
    }
}
