<?php

namespace App\Services\Fulfillment\Decision\Contracts;

use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\KeptPrice;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;

/** A connector that keeps the tariff of an account here says so with this beside `DescribesAConnector`. It answers out of what is kept and calls nobody. */
interface TellsPricesKeptHere
{
    /** Null where no price is kept or the kept one ran out: an unknown price is never a free delivery. */
    public function priceOf(AccountOfACompany $account, ?string $service, ParcelAsked $parcel): ?KeptPrice;
}
