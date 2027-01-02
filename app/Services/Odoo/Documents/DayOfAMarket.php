<?php

namespace App\Services\Odoo\Documents;

use Carbon\CarbonImmutable;

/** The day a moment falls on where the shop is. A sale at half past midnight belongs to the new day there, whatever the clock of the server says. */
final class DayOfAMarket
{
    public static function of(string $moment, string $country): string
    {
        $zone = config('gcc.storefronts.countries')[$country]['timezone'] ?? null;

        return CarbonImmutable::parse($moment, (string) config('app.timezone'))->setTimezone($zone ?: (string) config('app.timezone'))->toDateString();
    }
}
