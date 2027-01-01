<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Services\Fulfillment\OwnGoods\CashInSeveralParcels;
use App\Services\Fulfillment\OwnGoods\MoneyOfOwnGoods;

/** What a parcel of a direct carrier is worth and the cash collected with it: the one rule of {@see MoneyOfOwnGoods}, over the units of these parcels. */
class DirectMoney extends MoneyOfOwnGoods
{
    public function __construct(DirectUnits $units, CashInSeveralParcels $several)
    {
        parent::__construct($units, $several);
    }
}
