<?php

namespace App\Services\Markets;

use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontResolver;

/**
 * The day an offer begins and ends by. An offer is typed as days and has no hour, so it ends when the day ends, and in a market that was added that is midnight
 * on its own clock, in summer and in winter. The markets the platform started with, a panel, a queue and a command keep the day of the platform's clock.
 */
final class DayOfTheMarket
{
    /** Today in the market this request is served from. */
    public static function today(): string
    {
        return self::todayIn(StorefrontCatalog::storefront());
    }

    /** Today in a market that is named, or on the platform's clock where none is. */
    public static function todayIn(?string $storefront): string
    {
        $zone = $storefront !== null && MarketRegister::added($storefront) ? config('gcc.storefronts.countries.' . strtoupper($storefront) . '.timezone') : null;

        return (is_string($zone) && $zone !== '' ? now()->setTimezone($zone) : now())->format('Y-m-d');
    }

    /** @return array<string, string> today in each market that was added, by its code */
    public static function inEachAddedMarket(): array
    {
        $added = array_values(array_filter(StorefrontResolver::fromConfig()->configuredCountries(), MarketRegister::added(...)));

        return array_combine($added, array_map(self::todayIn(...), $added));
    }

    /**
     * Today in the market a row names, for a list that holds the rows of several. Without an added market it is one day, as it always was.
     *
     * @param string $column the column that names the market, as the query calls it
     * @return array{sql: string, bindings: list<string>}
     */
    public static function ofTheRow(string $column): array
    {
        $days = self::inEachAddedMarket();

        if ($days === []) {
            return ['sql' => '?', 'bindings' => [self::todayIn(null)]];
        }

        $bindings = [];
        foreach ($days as $code => $day) {
            array_push($bindings, $code, $day);
        }

        return ['sql' => "CASE {$column}" . str_repeat(' WHEN ? THEN ?', count($days)) . ' ELSE ? END', 'bindings' => [...$bindings, self::todayIn(null)]];
    }
}
