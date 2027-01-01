<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Services\Fulfillment\Support\ProviderConfig;

/** What only the carrier knows about a parcel: whether it takes it, from where, under which service, and what it asks for it. */
interface PlansForACarrier
{
    /** The account of this country and of no other. @throws DirectRefusal where there is none */
    public function account(string $country): ProviderConfig;

    /**
     * @return array<string, mixed> the columns of `direct_parcels` that are the carrier's to say
     * @throws DirectRefusal where this carrier does not take the parcel
     */
    public function columnsOf(DirectPlan $plan): array;
}
