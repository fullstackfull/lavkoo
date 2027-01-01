<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Services\Fulfillment\Providers\Oto\OtoMoney;

/** What a parcel of a direct carrier is worth and the cash collected with it: the one rule of {@see OtoMoney}, over the units of these parcels. */
class DirectMoney extends OtoMoney
{
    public function __construct(DirectUnits $units)
    {
        parent::__construct($units);
    }
}
