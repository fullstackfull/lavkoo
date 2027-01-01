<?php

namespace App\Services\Odoo\Taxes\Who;

use App\Models\OdooTaxAnswer;
use App\Services\Odoo\Taxes\TaxProposals;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;

/** The shops and countries whose tax answers the signed-in employee may open. A country without a shop is there too when something was found about its taxes, because a channel may sell into it. */
class TaxShops
{
    /** The register has a file of the European Union beside those of countries. Nobody is registered in a union. */
    private const A_UNION = 'EU';

    public function __construct(private readonly StaffCountryScope $scope, private readonly WhoPaysSuggestions $suggestions, private readonly TaxProposals $proposals)
    {
    }

    /** @return list<string> */
    public function countries(): array
    {
        $countries = [
            ...StorefrontResolver::fromConfig()->countriesOffered(),
            ...$this->suggestions->countries(),
            ...array_diff($this->proposals->countries(), [self::A_UNION]),
            ...OdooTaxAnswer::query()->distinct()->orderBy('country')->pluck('country')->all(),
        ];
        $allowed = $this->scope->boundCountries();

        return array_values(array_filter(array_unique($countries), static fn (string $country): bool => $allowed === null || in_array($country, $allowed, true)));
    }

    /** @return list<string> */
    public function shopsOf(string $country): array
    {
        return array_values(array_filter(
            StorefrontResolver::fromConfig()->storefrontsOffered(),
            static fn (string $storefront): bool => StorefrontCountry::of($storefront) === $country,
        ));
    }

    /** The country a request names, or the first when a page names none. Another's is not found. */
    public function country(mixed $asked): string
    {
        $countries = $this->countries();
        $country = blank($asked) ? ($countries[0] ?? null) : $asked;
        abort_unless(is_string($country) && in_array($country, $countries, true), 404);

        return $country;
    }
}
