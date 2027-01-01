<?php

use App\Services\Fulfillment\Providers\Oto\OtoGoods;
use App\Services\Fulfillment\Providers\Oto\OtoParcelsAtTheDesk;
use App\Services\Fulfillment\Providers\Oto\OtoTransactions;

/*
 * The shipping companies whose account can do more than send a parcel, by their code, with the class that speaks with each about goods and about money, and
 * the one that knows its parcels where the carrier keeps their record itself. What an account of theirs is really used for is said on its own page in the panel, where every switch is off until a person puts it on.
 */
return [
    'oto' => ['goods' => OtoGoods::class, 'money' => OtoTransactions::class, 'parcels' => OtoParcelsAtTheDesk::class],
];
