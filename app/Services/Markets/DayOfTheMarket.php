<?php

namespace App\Services\Markets;

use App\Services\Storefront\StorefrontCatalog;

/**
 * The day an offer begins and ends by. An offer is typed as days and has no hour, so it ends when the day ends, and in a market that was added that is midnight
 * on its own clock, in summer and in winter. The markets the platform started with, a panel, a queue and a command keep the day of the platform's clock.
 */
final class DayOfTheMarket
{
    public static function today(): string
    {
        $storefront = StorefrontCatalog::storefront();
        $zone = $storefront !== null && MarketRegister::added($storefront) ? config("gcc.storefronts.countries.{$storefront}.timezone") : null;

        return (is_string($zone) && $zone !== '' ? now()->setTimezone($zone) : now())->format('Y-m-d');
    }
}
