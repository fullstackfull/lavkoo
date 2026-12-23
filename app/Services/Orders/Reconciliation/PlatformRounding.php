<?php

namespace App\Services\Orders\Reconciliation;

use App\Services\Storefront\SmallestUnit;

/**
 * Whether a difference is one the platform's own arithmetic leaves, which is counted in a class of its own and is not called explained.
 *
 * Two sources are known, and only these two are recognised. Figures settled to the coin one by one and then added are out by up to half a coin each. And a
 * gateway may have been asked for an amount as a screen shows it: cut, or rounded, to the decimals the operator SHOWS money with, which are fewer than a
 * dinar has.
 */
final readonly class PlatformRounding
{
    public function __construct(private SmallestUnit $units, private int $decimalsShown)
    {
    }

    /** @param int $figures how many amounts were settled by themselves before they were added */
    public function ofAddedFigures(float $amount, float $against, string $currency, int $figures): bool
    {
        return abs($this->units->between(amount: $amount, against: $against, currencyCode: $currency)) * 2 < $figures + 1;
    }

    /** Whether the amount that was captured is the cost as a screen shows it. */
    public function ofAnAmountShown(float $captured, float $cost, string $currency): bool
    {
        $scale = 10 ** $this->decimalsShown;

        // Settled first, so that 0.29 * 100 is 29 and not the 28.999999 a float holds.
        return $this->units->areTheSame(amount: $captured, against: round($cost, $this->decimalsShown), currencyCode: $currency)
            || $this->units->areTheSame(amount: $captured, against: floor(round($cost * $scale, 6)) / $scale, currencyCode: $currency);
    }
}
