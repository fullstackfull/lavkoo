<?php

namespace App\Services\Marketing;

use App\Models\CustomerMarketingConsent;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which shop a marketing decision speaks for, on the way in and on the way out, and which company it was given to (A2-13, M-556).
 *
 * ON THE WAY IN a row names its market and, while storefronts are on, the same market again as its `storefront`: one shop is one market, and
 * every writer files a decision under the shop it is about ({@see MarketingMarket}). While storefronts are off nothing names a storefront and
 * the column stays null, which is what tells a row of the one-shop platform from a row of a shop among six.
 *
 * ANSWERED HERE RATHER THAN AT EACH CALL SITE. A scope threaded through arguments is a scope some future caller forgets, and a consent row that
 * cannot name the company it was given to is the one record a regulator would ask for.
 *
 * ON THE WAY OUT {@see aboutTheShop()} says which rows a shop may read as its own. It is the ONE reading rule, and it is written so that every
 * row recorded before a shop was the key keeps the meaning it was given:
 *
 *  - **a row that names a shop speaks for that shop**, whatever its `market` says. The market of such a row was once the market of the person's
 *    address, and what they answered is what they were asked on that shop;
 *  - **a row that names no shop** was recorded while the platform was one shop. It speaks for that shop, the home market's, and for the market it
 *    was filed under;
 *  - **a refusal also speaks for the market it was filed under**, whichever shop it names: a no is never read narrower than it was written.
 *
 * No row is rewritten and none is dropped for it, and a yes that names a shop is never read as a yes to another.
 *
 * `forCountry()` is the ONE reader of "who sells in this country" -- the order's own stamp
 * ({@see \App\Services\Storefront\OrderLegalEntitySnapshot}), the legal-acceptance receipt and the gateway-account pick all go through it --
 * so a customer's consent cannot name a company the sale does not.
 *
 * DORMANT AS SHIPPED, and that is not a new switch: with storefronts off a row names no storefront, and the registry answers nothing while legal
 * entities are off (which they are unless storefronts are on too), before its migrations have run, or while a country has no active company. A
 * row then carries the two nulls it always carried.
 */
final class MarketingConsentScope
{
    /** The shop a decision filed under this market is about, or null while storefronts are off and there is only one. */
    public static function storefrontOf(string $market): ?string
    {
        return StorefrontResolver::fromConfig()->isEnabled() ? MarketingConsent::market($market) : null;
    }

    /** The active selling company of this country, or null while the registry answers nothing for it. */
    public static function sellingCompanyId(string $country): ?int
    {
        $entity = app(LegalEntityRegistry::class)->forCountry($country);

        return $entity === null ? null : (int) $entity->id;
    }

    /** The rows that speak for the shop of this market, by the rule this class states. */
    public static function aboutTheShop(Builder $consents, string $market): Builder
    {
        $shop = MarketingConsent::market($market);

        return $consents->where(static fn (Builder $rows) => $rows
            ->where('storefront', $shop)
            ->orWhere(static fn (Builder $ofTheOneShop) => $ofTheOneShop
                ->whereNull('storefront')
                ->when($shop !== MarketingMarket::homeMarket(), static fn (Builder $filed) => $filed->where('market', $shop)))
            ->orWhere(static fn (Builder $refusals) => $refusals
                ->where('market', $shop)
                ->where('decision', CustomerMarketingConsent::DECISION_WITHDRAWN)));
    }
}
