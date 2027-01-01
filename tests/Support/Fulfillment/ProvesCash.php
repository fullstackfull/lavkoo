<?php

namespace Tests\Support\Fulfillment;

use App\Enums\Fulfillment\CarrierRole;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;

/** What the owner does before an account may collect cash: the contract is seen, and the work is given. */
trait ProvesCash
{
    protected function provesCash(string $provider, int $id, ?string $service = null, bool $isProved = true, bool $isGiven = true): void
    {
        $account = new AccountOfACompany(provider: $provider, id: $id);
        $may = app(WhatAnAccountMayDo::class);
        $may->proveRole($account, CarrierRole::CashAtTheDoor, isProved: $isProved, proof: 'made-up contract', on: '2027-01-01', service: $service);
        // What the contract does not have cannot be given, so only a yes is asked with a proof.
        $isProved || !$isGiven ? $may->giveRole($account, CarrierRole::CashAtTheDoor, isGiven: $isGiven, service: $service) : null;
    }
}
