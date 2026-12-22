<?php

namespace App\Models\Concerns;

use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Fulfillment\Support\ProviderAccount;

/**
 * A record that names the carrier account it went through: the id of that `integration_settings` row, and the country it was the account of
 * (`2027_02_22_100000`).
 *
 * Read from the row as it was loaded, so a record read before the columns were added says the same as one that names nothing: the platform-wide
 * account, which is the only one there was.
 */
trait NamesACarrierAccount
{
    public function accountId(): ?int
    {
        $id = $this->getAttributes()[ShipmentAccounts::COLUMN] ?? null;

        return $id === null ? null : (int) $id;
    }

    /** The country whose own account that was, '' for the platform-wide one. */
    public function accountCountry(): string
    {
        return (string) ($this->getAttributes()[ShipmentAccounts::COUNTRY_COLUMN] ?? '');
    }

    /** The account it names, to hand to whatever has to go on working under it. */
    public function accountOf(ProviderIdentity $provider): ProviderAccount
    {
        $id = $this->accountId();

        return $id === null
            ? ProviderAccount::ofCountry(provider: $provider, country: $this->accountCountry())
            : ProviderAccount::recorded(provider: $provider, id: $id, country: $this->accountCountry());
    }
}
