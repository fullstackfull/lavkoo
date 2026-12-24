<?php

namespace App\Services\Marketplace;

use App\Services\Storefront\StorefrontCurrency;

/**
 * To how many decimals an amount of a seller's is shown, and to how many it is kept (d:146).
 *
 * The order breakdown, the statement, the reconciliation, the fee preview and the ledger lines of a return each cut every figure to two decimals. That is
 * the riyal's own precision, so it leaves a Saudi figure the figure it is; it takes five fils off a line sold at 12.345 dinars, and a different few off each
 * figure of the same screen, so credits less debits stopped being the net printed under them. They all ask here now, and the number of decimals comes from
 * {@see StorefrontCurrency::decimalsKeptIn()}, which the order's own commission asks too.
 *
 * ## Shown, and kept
 *
 * An amount is SHOWN to the decimals of its currency, and never to fewer than two.
 *
 * The seller ledger and the commission recorded per line KEEP four decimals, two more than a riyal has. A fourth decimal of a dinar is half a coin nobody can
 * pay: 7.5% of 12.220 is 0.9165, which the order says is 0.917, and the net of 11.3035 left beside it is neither 12.220 less 0.917 nor any amount of money. So
 * an amount in a currency of three decimals is kept in whole coins from the moment it is worked out. The order, the ledger, the statement and the settlement
 * then hold one figure, and showing it changes nothing. The four decimals of every other currency stay, because the figures already kept with them do.
 *
 * It names no currency of its own: which one an amount is in is the row's to say, and {@see SellerRevenueCurrency::codeOf()} answers for a row that names none.
 */
final class SellerMoney
{
    private const FEWEST_DECIMALS = 2;

    private const DECIMALS_OF_THE_BOOKS = 4;

    private const A_CENT = 0.01;

    public function __construct(private readonly StorefrontCurrency $currencies)
    {
    }

    /** An amount as a seller reads it. */
    public function shown(string|int|float|null $amount, ?string $currency): float
    {
        return round((float) $amount, $this->currencies->decimalsKeptIn($currency));
    }

    /** An amount as the seller ledger and the commission of a line keep it. */
    public function kept(string|int|float $amount, ?string $currency): float
    {
        return round((float) $amount, $this->isKeptInWholeCoins($currency) ? $this->currencies->decimalsKeptIn($currency) : self::DECIMALS_OF_THE_BOOKS);
    }

    /**
     * The discount beside a price, as a seller reads the two.
     *
     * A percentage of a price is stored as it falls, and 10% of 12.345 dinars is 1.2345. Settled by itself it is shown as 1.235 between a price of 12.345 and a
     * sale the books keep as 11.111, which is a fils more than the price less that. Where only whole coins are kept the discount is therefore what lies
     * between the two, and the three figures add up.
     */
    public function shownDiscount(float $price, float $discount, ?string $currency): float
    {
        if ($this->isKeptInWholeCoins($currency)) {
            $discount = $this->shown(amount: $price, currency: $currency) - $this->kept(amount: $price - $discount, currency: $currency);
        }

        return $this->shown(amount: $discount, currency: $currency);
    }

    /** Whether the books hold no part of a coin of this currency, so a share of an amount has to be settled to the coin when it is taken. */
    public function isKeptInWholeCoins(?string $currency): bool
    {
        return $this->currencies->decimalsKeptIn($currency) > self::FEWEST_DECIMALS;
    }

    /**
     * How far apart two sums of one currency may be and still be the same money.
     *
     * A cent, where the fourth decimals of many lines are rounded together. Where only whole coins are kept there is nothing to round, and a cent would
     * be ten fils nobody is told about: half a coin is what the arithmetic of the machine itself can be out by, and no difference of a real coin is.
     */
    public function slackOf(?string $currency): float
    {
        return $this->isKeptInWholeCoins($currency) ? $this->coinOf($currency) / 2 : self::A_CENT;
    }

    /** The smallest amount of a currency there is. */
    public function coinOf(?string $currency): float
    {
        return 10 ** -$this->currencies->decimalsKeptIn($currency);
    }
}
