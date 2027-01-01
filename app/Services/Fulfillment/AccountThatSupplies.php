<?php

namespace App\Services\Fulfillment;

use App\Models\ProviderProductMapping;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Decision\Accounts\DecisionRecords;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\RowsOfAnAccount;

/**
 * Whose goods a product is: the account of the carrier whose item it is matched to.
 *
 * A product is matched once, so where the match is in a further account's list ({@see RowsOfAnAccount}) that account supplies it, whichever
 * country its warehouse stands in. Everything else is supplied by the account its shop's country has always had, as it was before a country
 * could have two. A further account that has gone or is switched off still supplies it: no other is used in its place.
 */
class AccountThatSupplies
{
    public function __construct(private readonly ProviderConnectionManager $connections)
    {
    }

    /**
     * @param string|null $market the country of the shop the product is sold in
     * @param string|null $variantKey one variant of it, null for the product as a whole
     */
    public function of(ProviderIdentity $provider, int $productId, ?string $market, ?string $variantKey = null): ProviderConfig
    {
        $ofTheCountry = $this->connections->config($provider, $market);
        if (!DecisionRecords::began()) {
            return $ofTheCountry;
        }

        $matches = ProviderProductMapping::where('provider', $provider->code())->where('product_id', $productId)->orderBy('id')->get();
        $match = $variantKey === null
            ? $matches->first(static fn (ProviderProductMapping $mapping): bool => (int) $mapping->getAttribute(RowsOfAnAccount::ACCOUNT) > 0)
            : $matches->firstWhere('variant_key', $variantKey) ?? $matches->firstWhere('variant_key', '');
        $further = (int) $match?->getAttribute(RowsOfAnAccount::ACCOUNT);

        return $further === 0 ? $ofTheCountry : $this->connections
            ->forAccount(ProviderAccount::recorded(provider: $provider, id: $further, country: (string) $match->getAttribute(RowsOfAnAccount::COLUMN)))
            ->config($provider);
    }
}
