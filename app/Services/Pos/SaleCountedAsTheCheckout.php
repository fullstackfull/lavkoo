<?php

namespace App\Services\Pos;

use App\Services\CartService;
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
     * Priced and added up as the checkout does it ({@see \App\Utils\OrderManager::processOrderGenerateData()}): the goods, less the coupon, plus the
     * tax of the lines, in that order, and rounded as the float it comes to. Where a sale comes to half a minor unit the noise in that float
     * decides the cent, so a sum taken in another order, or cleaned first, can be a cent away from what the same cart costs online: 413.30 less a
     * coupon of 396.00 and with 15% on top is 19.895 on paper, 19.894999999999946 in a float, and 19.89 at the checkout.
     *
     * That is why the three tills and the panels' screens have this one sum between them, and why it takes the lines in the order of their
     * products, which is the order every sale writes them in: a screen holds them as they were keyed.
     *
     * @param array<array-key, array{quantity: int|float|string, price: int|float|string, discount: int|float|string, product: mixed}> $lines the
     *        lines as the shelf prices them, each under the key its tax is asked for by
     * @param array<string, mixed> $taxConfig what `getTaxSystemType()` answers
     * @param mixed $extraDiscount a percentage, or an amount in the stored unit
     * @param string|null $market the one market the goods belong to, or null
     */
    public static function of(
        array   $lines,
        array   $taxConfig,
        mixed   $couponDiscount,
        mixed   $extraDiscount,
        mixed   $extraDiscountType,
        ?string $market,
    ): self {
        uasort($lines, static fn (array $one, array $other): int => $one['product']['id'] <=> $other['product']['id']);

        $goods = SellerApiCartPrice::goodsTotal(lines: $lines);
        // The whole cart's share of the coupon and not the coupon as it stands, because that is what the checkout takes off a shop's cart. The two
        // differ in the last bit, and free goods take nothing.
        $coupon = app(CartService::class)->aLinesShareOfACartDiscount(cartLevelAmount: $couponDiscount, lineSubtotal: $goods, cartSubtotal: $goods);
        $priced = SellerApiCartPrice::apportion(
            lines: $lines,
            taxConfig: $taxConfig,
            couponDiscountAmount: $coupon,
            extraDiscount: $extraDiscount,
            extraDiscountType: $extraDiscountType,
        );
        $lineTaxes = array_combine(array_keys($lines), array_column($priced, 'applied_tax_amount'));

        return self::rounded(
            cost: $goods - $coupon - array_sum(array_column($priced, 'extra_discount')) + array_sum($lineTaxes),
            lineTaxes: $lineTaxes,
            market: $market,
        );
    }

    /** @param array<array-key, float> $lineTaxes the tax of each whole line, unrounded */
    private static function rounded(float $cost, array $lineTaxes, ?string $market): self
    {
        return withinTheMarketOf(market: $market, callback: static function () use ($cost, $lineTaxes, $market): self {
            $places = WalletOrderDebit::places();
            $walletDebit = WalletOrderDebit::forOrderAmount($cost);
            // Zero is added to both figures, because a cart discounted to nothing can round to minus zero.
            $taxAmount = round(array_sum($lineTaxes), $places) + 0.0;

            return new self(
                amount: $walletDebit->amountInUsd() + 0.0,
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
}
