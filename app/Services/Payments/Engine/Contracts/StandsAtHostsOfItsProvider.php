<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\AccountInUse;

/** A connector whose accounts write down where their provider answers. Any other has that address in its code, or refuses a wrong one before it sends. */
interface StandsAtHostsOfItsProvider
{
    /** Whether the address of the account is one the contract with the provider names. */
    public function isAtItsProvider(AccountInUse $account): bool;
}
