<?php

namespace App\Services\Storefront;

/**
 * How far apart two amounts of one currency are, counted in the smallest coin that currency has.
 *
 * "To the cent" is a rule about riyals. A dinar has a thousand fils, so a comparison that lets a hundredth pass lets ten of them pass, and the
 * difference it was written to find is never shown. Every reconciliation asks here instead, and the number of decimals is
 * {@see StorefrontCurrency::decimalsOf()}'s answer, which is the one an amount is charged with.
 *
 * Settling one figure to a payable amount moves it by half a coin at most, so up to half a coin is the same money and anything more is one coin at least.
 */
final class SmallestUnit
{
    /** A millionth of a coin is how the machine holds a number, not money: dropped before half a coin is judged. */
    private const DECIMALS_OF_A_COIN = 6;

    public function __construct(private readonly StorefrontCurrency $currencies)
    {
    }

    /** Whole coins between the two amounts, signed as `$amount - $against`; zero when they are the same money. */
    public function between(float $amount, float $against, string $currencyCode): int
    {
        $coins = round(($amount - $against) * 10 ** $this->currencies->decimalsOf($currencyCode), self::DECIMALS_OF_A_COIN);

        return (int) round($coins, 0, PHP_ROUND_HALF_DOWN);
    }

    public function areTheSame(float $amount, float $against, string $currencyCode): bool
    {
        return $this->between(amount: $amount, against: $against, currencyCode: $currencyCode) === 0;
    }

    /** An amount settled to the coin, which is how a person reads it. */
    public function settled(float $amount, string $currencyCode): float
    {
        return round($amount, $this->currencies->decimalsOf($currencyCode));
    }

    /** An amount written with the decimals of its currency, and the currency beside it, because a figure without one is not money. */
    public function written(float $amount, string $currencyCode): string
    {
        return number_format($this->settled(amount: $amount, currencyCode: $currencyCode), $this->currencies->decimalsOf($currencyCode), '.', '') . ' ' . $currencyCode;
    }
}
