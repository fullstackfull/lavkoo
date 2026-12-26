<?php

namespace App\Services\Markets;

use ResourceBundle;

/**
 * How many decimals the money of a currency really has, which is what every payment provider counts an amount in.
 *
 * ICU, which PHP's intl carries, says which three letters are a currency. It does not say the decimals: ICU's count is the one amounts are WRITTEN with in the
 * shops of a country, and for the pound of Syria or the dinar of Iraq that is none, where ISO 4217 gives two and three. So the count is ISO 4217's (list one,
 * maintained by SIX): two, except for the currencies below.
 */
final class WorldCurrency
{
    private const DECIMALS_OF_MOST = 2;

    private const WITHOUT_DECIMALS = ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    private const OF_THREE_DECIMALS = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    private const OF_FOUR_DECIMALS = ['CLF', 'UYW'];

    /** In ISO 4217 since 2024 and 2025, and not yet in every ICU that is installed. */
    private const NEWER_THAN_ICU = ['XCG', 'ZWG'];

    /** Null for three letters that are no currency. */
    public static function decimalsOf(string $code): ?int
    {
        return match (true) {
            in_array($code, self::WITHOUT_DECIMALS, true) => 0,
            in_array($code, self::OF_THREE_DECIMALS, true) => 3,
            in_array($code, self::OF_FOUR_DECIMALS, true) => 4,
            in_array($code, self::NEWER_THAN_ICU, true), self::isKnownToIcu($code) => self::DECIMALS_OF_MOST,
            default => null,
        };
    }

    private static function isKnownToIcu(string $code): bool
    {
        $currencies = ResourceBundle::create('en', 'ICUDATA-curr')?->get('Currencies');

        return $currencies instanceof ResourceBundle && $currencies->get($code) !== null;
    }
}
