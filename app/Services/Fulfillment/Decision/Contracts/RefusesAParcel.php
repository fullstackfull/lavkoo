<?php

namespace App\Services\Fulfillment\Decision\Contracts;

use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\Reason;

/** A connector whose company does not take every parcel says why with this, beside `DescribesAConnector`: too heavy, goods it does not carry. It calls nobody. */
interface RefusesAParcel
{
    /** @return list<Reason> empty where the company takes it */
    public function refusals(AccountOfACompany $account, ?string $service, ParcelAsked $parcel): array;
}
