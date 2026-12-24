<?php

namespace App\Services\Storefront;

use Illuminate\Http\Request;

/**
 * The countries whose shoppers are offered auctions (B-02).
 *
 * The Auction add-on is not part of this repository and its products name no country, so an auction cannot be told apart by the market it belongs to. What
 * can be told is where auctions are offered at all: in the countries of `gcc.storefronts.auctions.countries`, which names none as it ships and then means
 * the default storefront's country. Everywhere else a shopper finds no auction, no way to one, and no page behind an address they still have.
 *
 * It adds the market's condition to what each place asks already (whether the add-on is published, whether the feature is on) and replaces none of it.
 * While storefronts are off the answer is always yes. The admin and seller panels serve no storefront and are never asked; nor is a payment that is on its
 * way, which is finished wherever it was started.
 */
final class AuctionMarkets
{
    /** Whether the storefront of this request is offered auctions. A request that serves none, such as a panel's, is not narrowed. */
    public function areOfferedHere(): bool
    {
        if (!$this->isNarrowed()) {
            return true;
        }

        $country = StorefrontCatalog::country();

        return $country === null || $this->areOfferedIn(country: $country);
    }

    /** The same question asked of a request before a storefront is bound to it: the add-on's own routes carry no middleware that binds one. */
    public function areOfferedTo(Request $request): bool
    {
        return !$this->isNarrowed()
            || $this->areOfferedIn(country: StorefrontResolver::fromConfig()->contextForRequest(request: $request)->country);
    }

    private function areOfferedIn(string $country): bool
    {
        return in_array($country, $this->countries(), true);
    }

    private function isNarrowed(): bool
    {
        return (bool) config('gcc.storefronts.enabled', false);
    }

    /** @return list<string> */
    private function countries(): array
    {
        $resolver = StorefrontResolver::fromConfig();
        $named = array_map(static fn (string $country): string => strtoupper(trim($country)), (array) config('gcc.storefronts.auctions.countries', []));
        $known = array_values(array_intersect($resolver->countriesServed(), $named));

        return $known === [] ? [StorefrontCountry::of($resolver->defaultCountry())] : $known;
    }
}
