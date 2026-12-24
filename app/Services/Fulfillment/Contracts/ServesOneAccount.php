<?php

namespace App\Services\Fulfillment\Contracts;

use App\Services\Fulfillment\Support\ProviderAccount;

/**
 * An adapter that can be built for one account of its carrier.
 *
 * One carrier code is ONE adapter with several accounts, so an adapter that cannot be told which one it speaks for can only ever use the
 * platform-wide account -- and is refused for any other, because a parcel sent on another company's account is billed to that company.
 */
interface ServesOneAccount
{
    /** The same adapter, calling with this account's credentials to this account's address and reading this account's maps, and nothing else. */
    public function forAccount(ProviderAccount $account): ProviderAdapter;
}
