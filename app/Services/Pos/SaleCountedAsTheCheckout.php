<?php

namespace App\Services\Pos;

use App\Services\Customer\WalletOrderDebit;
use App\Services\OperationalCosts\Support\Money;

/**
 * One counter sale counted the way the checkout counts an order it takes from the wallet: added up in the unit the books are kept in, and
 * rounded half up once ({@see WalletOrderDebit}). What all three tills charge under {@see HowATillCountsASale::AS_THE_CHECKOUT_DOES}.
 *
 * Every figure here is in the stored unit and none is converted: this is the order's amount, the balance's measure and the wallet's debit as
 * they stand. The one figure that arrives in another unit is cash, which a customer hands over in the money the till shows.
 *
 * THE MARKET of the goods is put in force around the rounding, because the places are the checkout's too: two, or the three of a dinar where
 * that market sells in its own currency and `gcc.wallet.debit_in_the_markets_minor_unit` is on. A till serves no storefront, so asked bare it
 * would answer two whatever the switch says.
 */
final readonly class SaleCountedAsTheCheckout
{
    /**
     * @param float $amount what the sale costs
     * @param float $taxAmount the tax inside that figure, a whole number of minor units like it
     * @param int $places the decimals of one minor unit
     * @param array<array-key, Money> $lineTaxes each line's share of that tax, under the key the line was handed in with
     */
    private function __construct(
        public float             $amount,
        public float             $taxAmount,
        public int               $places,
        private array            $lineTaxes,
        private WalletOrderDebit $walletDebit,
        private ?string          $market,
    ) {
    }

    /**
     * @param float $cost what the sale comes to before any rounding: the goods, less the discounts of the cart, plus the tax
     * @param array<array-key, float> $lineTaxes the tax of each whole line, unrounded, in the order the sale writes its lines
     * @param string|null $market the one market the goods belong to, or null
     */
    public static function of(float $cost, array $lineTaxes, ?string $market): self
    {
        return withinTheMarketOf(market: $market, callback: static function () use ($cost, $lineTaxes, $market): self {
            $places = WalletOrderDebit::places();
            $walletDebit = WalletOrderDebit::forOrderAmount(self::withoutFloatNoise(amount: $cost, places: $places));
            $taxAmount = round(self::withoutFloatNoise(amount: array_sum($lineTaxes), places: $places), $places);

            return new self(
                amount: $walletDebit->amountInUsd(),
                taxAmount: $taxAmount,
                places: $places,
                lineTaxes: Money::of($taxAmount)->acrossParts(exactParts: $lineTaxes, scale: $places),
                walletDebit: $walletDebit,
                market: $market,
            );
        });
    }

    public function taxOfLine(int|string $line): float
    {
        return $this->lineTaxes[$line]->toFloat();
    }

    /** The checkout's own check. What is debited after it is this sale's amount, so the two cannot be different figures. */
    public function isCoveredBy(float|int|string|null $walletBalance): bool
    {
        return $this->walletDebit->isCoveredBy(walletBalanceInUsd: $walletBalance);
    }

    /**
     * What the order records as paid when `$tendered` was handed over, in the money the till shows.
     *
     * The till shows the sale floored at the decimals the shop displays, so what a customer reads and pays can be worth a fraction less than
     * the sale once it is turned back: a sale of 10.01 is shown as 37.53 at 3.75, and 37.53 is 10.008. Cash that reaches the figure shown has
     * therefore paid the sale. Cash that does not is recorded as it was stated, so a shortfall stays visible.
     */
    public function paidInCash(float $tendered): float
    {
        return withinTheMarketOf(market: $this->market, callback: function () use ($tendered): float {
            $paid = (float) currencyConverter(amount: $tendered);
            $shown = (float) usdToDefaultCurrency(amount: $this->amount);

            return round($tendered, MONEY_NOISE_DIGITS) >= round($shown, MONEY_NOISE_DIGITS) ? max($this->amount, $paid) : $paid;
        });
    }

    /**
     * Half a minor unit is a tie a float often cannot hold: 21.315 is added up as 21.314999999999998, and the half would be lost. The noise is
     * taken off by name rather than left to how much of it `round()` forgives. A cart discounted to nothing comes to zero and not to minus zero.
     */
    private static function withoutFloatNoise(float $amount, int $places): float
    {
        return round($amount, $places + MONEY_NOISE_DIGITS) + 0.0;
    }
}
