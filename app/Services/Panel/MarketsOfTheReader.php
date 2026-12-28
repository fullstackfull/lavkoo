<?php

namespace App\Services\Panel;

use App\Models\Admin;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Eloquent\Builder;

/** The markets whose rows a list of the panel shows to whoever reads it, and whether the amounts of that list are all of one money. */
final readonly class MarketsOfTheReader
{
    public function __construct(private StaffCountryScope $scopes)
    {
    }

    /** @return list<string> none while the platform is one market */
    public function of(?Admin $admin): array
    {
        $storefronts = StorefrontResolver::fromConfig();

        if (!$storefronts->isEnabled()) {
            return [];
        }

        $granted = $this->scopes->countriesOf(admin: $admin);

        return $granted === null ? $storefronts->configuredCountries() : array_values(array_intersect($storefronts->configuredCountries(), $granted));
    }

    /** @return list<string> the markets these rows were sold in; a row that names none is of the first market */
    public function ofRows(Builder $rows): array
    {
        $storefronts = StorefrontResolver::fromConfig();

        return $storefronts->isEnabled()
            ? $rows->toBase()->distinct()->pluck('storefront_country')->map(static fn (?string $market): string => $market ?: $storefronts->defaultCountry())->unique()->values()->all()
            : [];
    }

    /**
     * Whether one amount of the list can stand above another. 7 Kuwaiti dinars are more than 20 riyals, so a list that holds both has no order by amount.
     *
     * @param list<string> $markets {@see of()}, {@see ofRows()}
     */
    public function shareOneMoney(array $markets, ?string $chosen = null): bool
    {
        $storefronts = StorefrontResolver::fromConfig();
        $read = $chosen !== null && in_array($chosen, $markets, true) ? [$chosen] : $markets;

        return count(array_unique(array_map(static fn (string $market): string => $storefronts->currencyOf(countryCode: $market), $read))) < 2;
    }
}
