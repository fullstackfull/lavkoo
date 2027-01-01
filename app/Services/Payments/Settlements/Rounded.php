<?php

namespace App\Services\Payments\Settlements;

use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\StorefrontCurrency;

/** An amount in the coins of its currency: two places for a dirham, three for a dinar. */
final class Rounded
{
    public function __construct(private readonly StorefrontCurrency $currencies)
    {
    }

    public function in(Money $amount, string $currency): Money
    {
        return $amount->round($this->placesOf($currency));
    }

    public function placesOf(string $currency): int
    {
        return $this->currencies->decimalsOf($currency);
    }
}
