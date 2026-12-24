<?php

namespace App\Models\Scopes;

use App\Services\Marketplace\SellerMarketScope;

/**
 * The ways of being paid out that whoever is asking may use (A1-10). A country's company pays its own shops, so a row here names a COUNTRY, and two shops of
 * one country are paid the same ways. A person of a shop is offered the ways of the countries they answer for; one whose shop is limited to none is offered
 * every way, and what a withdrawal may be filed against is asked again by {@see \App\Services\Marketplace\VendorWithdrawalMethod}.
 */
final class WithdrawalMethodMarketScope extends OneMarketsSettingsRowScope
{
    /** @return list<string>|null */
    protected function marketsInForce(): ?array
    {
        $sellers = app(SellerMarketScope::class);

        return parent::marketsInForce() ?? $sellers->marketsThatNarrow(grant: $sellers->boundGrant() ?? $sellers->panelGrant());
    }
}
