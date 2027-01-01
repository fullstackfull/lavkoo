<?php

namespace App\Services\Fulfillment\Decision\Data;

/** A person names the company for one parcel. What its contract does not cover stays refused, and a ban of the owner too. */
final readonly class ManualChoice
{
    public function __construct(public AccountOfACompany $account, public ?string $service = null, public ?int $by = null)
    {
    }
}
