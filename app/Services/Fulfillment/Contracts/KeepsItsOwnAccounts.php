<?php

namespace App\Services\Fulfillment\Contracts;

use App\Services\Fulfillment\Support\ProviderConfig;

/**
 * Where the accounts of a carrier are kept when one row per country is not enough: a shop may hold several accounts of one platform in one country,
 * a company's and a brand's, and a test one beside the live one. Named in `config/fulfillment.php` under `account_book`.
 *
 * Such a carrier has no account that serves by default. An operation names the account it is done under, or it is not done.
 */
interface KeepsItsOwnAccounts
{
    /** @return list<ProviderConfig> */
    public function accounts(): array;

    public function account(int $id): ?ProviderConfig;
}
