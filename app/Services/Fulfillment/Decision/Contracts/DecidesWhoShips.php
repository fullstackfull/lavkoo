<?php

namespace App\Services\Fulfillment\Decision\Contracts;

use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\WhoShips;

/**
 * The one answer to "who ships this parcel". The basket, the checkout, the panel, the app and the queue before a booking all ask it, with the place the goods
 * really leave from.
 *
 * First what is not allowed is put aside, then the order the owner gave is followed. It calls no company, writes nothing, and never takes the first of a list:
 * where nothing tells two apart, or nobody may, the answer is the reason and what can be repaired.
 */
interface DecidesWhoShips
{
    public function decide(ParcelAsked $parcel): WhoShips;
}
