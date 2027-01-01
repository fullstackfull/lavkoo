<?php

namespace App\Services\Payments\Iraq\AsiaPay;

use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\ExactAmount;
use Brick\Math\BigDecimal;

/**
 * AsiaPay is told dinars with two decimals (`15000.00`) and answers with three (`1250.000`). Both are the same dinars: nothing is multiplied, and the two are
 * compared as decimals. A third decimal that is not zero has no place in a request, and the amount is then refused.
 */
final class AsiaPayMoney
{
    public const CURRENCY = 'IQD';

    public const PLACES = 2;

    /** @throws AmountNotExact */
    public static function of(string $amount, string $currency): ExactAmount
    {
        return strtoupper($currency) === self::CURRENCY
            ? ExactAmount::of(amount: $amount, currency: $currency, places: self::PLACES)
            : throw new AmountNotExact(amount: $amount, currency: $currency);
    }

    public static function text(ExactAmount $amount): string
    {
        return (string) BigDecimal::ofUnscaledValue($amount->units, self::PLACES);
    }

    /** What an answer says, null where it says nothing or something that is no amount. */
    public static function unitsIn(string $said): ?int
    {
        try {
            return preg_match('/^\d{1,13}(\.\d+)?$/D', $said) === 1 ? self::of(amount: $said, currency: self::CURRENCY)->units : null;
        } catch (AmountNotExact) {
            return null;
        }
    }
}
