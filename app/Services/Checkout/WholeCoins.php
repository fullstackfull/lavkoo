<?php

namespace App\Services\Checkout;

use App\Services\Storefront\StorefrontCurrency;

/**
 * An amount of an order in whole coins of the money it is charged in, half a coin up: the fils of a dinar, the halala of a riyal.
 *
 * Every part an order is printed from is counted so before the order is written, and the parts add up to its total. Where the books are kept in
 * another money than the one charged, a stored figure is no number of coins and is left as it is.
 */
final class WholeCoins
{
    public static function of(float|int $amount): float
    {
        return self::theBooksAreInTheMoneyCharged() ? round((float) $amount, self::places()) + 0.0 : (float) $amount;
    }

    public static function places(): int
    {
        $currencies = app(StorefrontCurrency::class);
        $code = $currencies->currencyCodeInForce();

        return max(StorefrontCurrency::DEFAULT_DECIMALS, $code === null ? $currencies->platformDecimals() : $currencies->decimalsKeptIn($code));
    }

    public static function theBooksAreInTheMoneyCharged(): bool
    {
        return abs((float) usdToDefaultCurrency(amount: 1) - 1) < 0.000001;
    }
}
