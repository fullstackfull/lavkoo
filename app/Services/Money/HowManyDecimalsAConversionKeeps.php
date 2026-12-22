<?php

namespace App\Services\Money;

use App\Models\Currency;
use App\Services\Storefront\StorefrontCurrency;

/**
 * How many decimals {@see \App\Utils\Convert::default()} keeps of a figure it converts into the platform's default currency.
 *
 * It has always kept two, whichever currency that is. The Kuwaiti dinar, the Bahraini dinar and the Omani rial have three (ISO 4217), so
 * a store whose default currency is one of them loses the last: 10.01 dollars at 0.307 is 3.073 dinars and is answered as 3.07.
 *
 *   'two_as_today'        the default: two decimals, whatever the currency
 *   'the_currencys_own'   the decimals of the platform's default currency, and never fewer than two
 *
 * **It is a setting because it moves money, not only a figure on a screen.** The apps' formula in
 * {@see \App\Services\Loyalty\WhatAPointIsWorth} is `points / rate * Convert::default(1)`, so in a multi_currency store whose default
 * currency is the Kuwaiti dinar at 0.307, a dollar's worth of points is credited as 0.31 today and as 0.307 on the second reading. What a
 * point is worth is financial decision 1, so this is part of that question and ships off as its answer does (docs/gcc/DECISIONS.md). An
 * unrecognised value is read as the default.
 *
 * Where the default currency has two decimals, the Saudi riyal among them, the two readings are one figure.
 */
final class HowManyDecimalsAConversionKeeps
{
    public const SETTING = 'gcc.storefronts.currency.how_many_decimals_a_conversion_keeps';

    public const TWO_AS_TODAY = 'two_as_today';

    public const THE_CURRENCYS_OWN = 'the_currencys_own';

    /** @var list<string> */
    private const READINGS = [self::TWO_AS_TODAY, self::THE_CURRENCYS_OWN];

    /** What a conversion has always kept, and the fewest it ever keeps: a currency configured with fewer cannot shorten a money figure. */
    private const TWO_PLACES = 2;

    public static function reading(): string
    {
        $chosen = (string) config(self::SETTING, self::TWO_AS_TODAY);

        return in_array($chosen, self::READINGS, true) ? $chosen : self::TWO_AS_TODAY;
    }

    /** The default reading answers before anything is read: a store that converts nothing may hold no `currencies` table at all. */
    public static function forTheDefaultCurrency(): int
    {
        if (self::reading() === self::TWO_AS_TODAY) {
            return self::TWO_PLACES;
        }

        $defaultCurrency = Currency::find(getWebConfig(name: 'system_default_currency'));

        return max(self::TWO_PLACES, app(StorefrontCurrency::class)->decimalsOf(currencyCode: trim((string) $defaultCurrency?->code)));
    }
}
