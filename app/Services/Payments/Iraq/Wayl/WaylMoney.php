<?php

namespace App\Services\Payments\Iraq\Wayl;

use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\ExactAmount;

/** Wayl counts whole dinars: 25,000 is told as 25000 and answered as 25000. An amount with a fraction of a dinar is refused, never rounded. */
final class WaylMoney
{
    public const CURRENCY = 'IQD';

    /** @throws AmountNotExact */
    public static function of(string $amount, string $currency): ExactAmount
    {
        return strtoupper($currency) === self::CURRENCY
            ? ExactAmount::of(amount: $amount, currency: $currency, places: 0)
            : throw new AmountNotExact(amount: $amount, currency: $currency);
    }

    public static function least(): int
    {
        return (int) config('wayl.least');
    }
}
