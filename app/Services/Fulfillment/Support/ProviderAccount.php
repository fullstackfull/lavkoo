<?php

namespace App\Services\Fulfillment\Support;

use App\Services\Fulfillment\Contracts\ProviderIdentity;

/**
 * ONE account of a carrier: the row of `integration_settings` whose credentials, address, switches and field maps an operation runs under.
 *
 * It is a VALUE that is handed down, never something looked up on the way. Whoever starts an operation says whose account it is for, and
 * everything that operation touches is built for that one ({@see \App\Services\Fulfillment\Contracts\ServesOneAccount}), so two shipments of
 * one worker run cannot borrow each other's -- which is what an "account in force" kept anywhere would sooner or later allow.
 *
 * The id is the RECORD a shipment carries and wins wherever it is known: that row and no other, so an account that has gone is an operation
 * refused and never one moved to whichever account is left. Without an id it is the account of exactly this country, '' being the platform-wide
 * one, which is the only account every installation has. Falling back from a country to the platform-wide account is a CHOICE, and it is made in
 * one place, by `ProviderConnectionManager::config()`, before a shipment leaves -- never here.
 */
final class ProviderAccount
{
    private function __construct(
        public readonly ProviderIdentity $provider,
        public readonly ?int $id,
        public readonly string $country,
        public readonly bool $isFurther = false,
    ) {
    }

    /** The account of this country and of no other, '' being the platform-wide one; it may not have been opened yet. */
    public static function ofCountry(ProviderIdentity $provider, string $country): self
    {
        return new self(provider: $provider, id: null, country: $country);
    }

    /** The account a record names, with the country it was the account of when the record was made. */
    public static function recorded(ProviderIdentity $provider, int $id, string $country): self
    {
        return new self(provider: $provider, id: $id, country: $country);
    }

    /** An account a country has beside the one it always had. It is only ever named by its id ({@see RowsOfAnAccount}). */
    public static function further(ProviderIdentity $provider, int $id, string $country): self
    {
        return new self(provider: $provider, id: $id, country: $country, isFurther: true);
    }

    /** What its rows in the carrier's lists are kept under. */
    public function listKey(): string
    {
        return RowsOfAnAccount::keyOf(country: $this->country, furtherAccount: $this->isFurther ? $this->id : null);
    }

    /** Is this the account that belongs to no country in particular, the one a carrier without bound accounts can still speak for? */
    public function isPlatformWide(): bool
    {
        return $this->country === '';
    }
}
