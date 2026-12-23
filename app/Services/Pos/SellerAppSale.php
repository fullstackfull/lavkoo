<?php

namespace App\Services\Pos;

use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCurrency;

/**
 * One sale of the seller app's till: its lines priced from the shelf, what they come to, and what pays for it.
 *
 * Every figure here is in the unit `products.unit_price` is kept in, which is the unit an order, its lines and a wallet are kept in too, so
 * none of them is converted on its way to a row. The sale divided its own total by the default currency's rate once more, for the balance,
 * for the wallet's debit and for `orders.paid_amount`: at a rate of 3.75 a sale of 10.01 took 2.67 from the customer.
 *
 * Two figures do arrive in another unit, because a cashier types them in the money the app shows: an extra discount given as an amount, and
 * the cash. Each is converted once, inside the market of the goods, and that is the only conversion a sale of this till makes. The cash was
 * compared with the stored total as it was typed, so at the same rate a quarter of the price passed for the whole of it.
 *
 * What the sale comes to is charged as it stands, which is this till's own way of counting, or as the one figure all three tills and the
 * checkout share ({@see HowATillCountsASale}).
 */
final readonly class SellerAppSale
{
    /**
     * `PriceConverter.discountCalculationWithOutSymbol()` writes a percentage discount with this many decimals wherever the app shows the shop's
     * own money.
     */
    private const PLACES_OF_A_PERCENTAGE_DISCOUNT = 2;

    /**
     * @param list<array<string, mixed>> $lines the lines in the order the sale writes them, each with its `applied_tax_amount`
     * @param float $amount what the sale costs
     * @param float $taxAmount the tax of all its lines
     * @param int|null $places the decimals those figures are counted at, or null where they are not rounded
     * @param mixed $extraDiscount as the order records it: a percentage, or an amount in the stored unit
     * @param float $cost what the sale comes to before any rounding, which is what the app rounds to show
     * @param float $extraDiscountAmount what the extra discount takes off this sale
     * @param SaleCountedAsTheCheckout|null $countedSale null as the setting ships
     */
    private function __construct(
        public array                      $lines,
        public float                      $amount,
        public float                      $taxAmount,
        public ?int                       $places,
        public mixed                      $extraDiscount,
        private float                     $cost,
        private float                     $extraDiscountAmount,
        private bool                      $extraDiscountIsAPercentage,
        private ?SaleCountedAsTheCheckout $countedSale,
        private ?string                   $market,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $lines the cart's lines as the shelf prices them: `quantity`, `price`, `discount` and `product`
     * @param array<string, mixed> $taxConfig what `getTaxSystemType()` answers
     * @param float|int|string|null $couponDiscount what {@see SellerAppTillCoupon} granted
     * @param mixed $postedExtraDiscount what the cashier typed
     */
    public static function of(
        array                 $lines,
        array                 $taxConfig,
        float|int|string|null $couponDiscount,
        mixed                 $postedExtraDiscount,
        mixed                 $extraDiscountType,
    ): self {
        $market = StorefrontCatalog::soleMarketOf(products: array_column($lines, 'product'));
        $extraDiscount = SellerApiCartPrice::extraDiscountInTheStoredUnit(
            figure: $postedExtraDiscount,
            type: $extraDiscountType,
            market: $market,
        );

        $priced = SellerApiCartPrice::apportion(
            lines: $lines,
            taxConfig: $taxConfig,
            couponDiscountAmount: $couponDiscount,
            extraDiscount: $extraDiscount,
            extraDiscountType: $extraDiscountType,
        );
        $cost = SellerApiCartPrice::total(lines: $lines, priced: $priced);
        $lineTaxes = array_column($priced, 'applied_tax_amount');
        // A sale about to be refused is not counted: a posted discount can take its cost as far below zero as a figure goes.
        $countedSale = HowATillCountsASale::followsTheCheckout() && !self::isLessThanNothing(cost: $cost)
            ? SaleCountedAsTheCheckout::of(
                lines: $lines,
                taxConfig: $taxConfig,
                couponDiscount: $couponDiscount,
                extraDiscount: $extraDiscount,
                extraDiscountType: $extraDiscountType,
                market: $market,
            )
            : null;
        if ($countedSale !== null) {
            $lineTaxes = array_map($countedSale->taxOfLine(...), array_keys($lineTaxes));
        }

        return new self(
            lines: array_map(
                static fn (array $line, array $shares, float $lineTax): array => ['applied_tax_amount' => $lineTax] + $line + $shares,
                $lines,
                $priced,
                $lineTaxes,
            ),
            amount: $countedSale?->amount ?? $cost,
            taxAmount: $countedSale?->taxAmount ?? array_sum($lineTaxes),
            places: $countedSale?->places,
            extraDiscount: $extraDiscount,
            cost: $cost,
            extraDiscountAmount: array_sum(array_column($priced, 'extra_discount')),
            extraDiscountIsAPercentage: $extraDiscountType === 'percent',
            countedSale: $countedSale,
            market: $market,
        );
    }

    /** A cart discounted past its own goods. */
    public function comesToLessThanNothing(): bool
    {
        return self::isLessThanNothing(cost: $this->cost);
    }

    public function isCoveredBy(float|int|string|null $walletBalance): bool
    {
        return $this->countedSale?->isCoveredBy(walletBalance: $walletBalance) ?? $walletBalance >= $this->amount;
    }

    /**
     * Whether a posted payment is one the order can record: a finite number that is not below zero, or nothing at all. The figure of a sale that
     * neither the balance nor the drawer answers for is written as it was posted, so minus five was the payment of a paid card sale.
     */
    public static function isAPaymentAnOrderCanRecord(mixed $posted): bool
    {
        return $posted === null || (is_numeric($posted) && is_finite((float) $posted) && (float) $posted >= 0);
    }

    /**
     * Whether the cash handed over, in the money the app shows, pays for this sale: it reaches the sale's own figure, or the figure the app can
     * be asking for it, which is as often a fraction under it. Measured against the exact total alone, 12 of 31 prices with 15% on top could not
     * be sold for the cash the screen asked for, and each refusal was read by the app as a server to be tried again later.
     */
    public function isPaidBy(float $tendered): bool
    {
        return withinTheMarketOf(
            market: $this->market,
            callback: fn (): bool => round($tendered, MONEY_NOISE_DIGITS)
                >= round(min($this->amount * defaultCurrencyRate(), $this->leastTheAppAsksFor()), MONEY_NOISE_DIGITS),
        );
    }

    /**
     * What the order records as paid: the sale's own figure where the wallet paid, and otherwise what was typed, in the stored unit. Counted as
     * the checkout counts it, every sale that is not cash records the sale's own figure: what was typed is the screen's rounding of it.
     *
     * Cash that was accepted records at least the order's amount. The figure on the screen is rounded, so what it is worth can lie a fraction
     * under the total it stood for, and a sale paid in full would be recorded as short.
     */
    public function paidAmount(?string $paymentMethod, float $tendered): float
    {
        if ($paymentMethod === 'wallet' || ($this->countedSale !== null && $paymentMethod !== 'cash')) {
            return $this->amount;
        }

        return withinTheMarketOf(market: $this->market, callback: function () use ($paymentMethod, $tendered): float {
            $paid = (float) currencyConverter(amount: $tendered);

            return $paymentMethod === 'cash' ? max($this->amount, $paid) : $paid;
        });
    }

    /** Asked so that a cost which is not a number is refused with one that is below zero. */
    private static function isLessThanNothing(float $cost): bool
    {
        return !(round($cost, MONEY_NOISE_DIGITS) >= 0);
    }

    /**
     * The least the app can be showing for this sale, in the money it shows it in.
     *
     * The app does not show this class's total. It adds the same terms up itself and rounds the sum to the nearest unit of the currency
     * (`pos_screen.dart`, `PriceConverter.convertPriceWithoutSymbol()`), so what a cashier reads and a customer hands over is as often under
     * the exact total as over it, and a percentage discount has been rounded once already before it is taken off. So the app's own steps are
     * taken here, with a tie read down: half a unit is the nearest unit either way in binary.
     */
    private function leastTheAppAsksFor(): float
    {
        $rate = defaultCurrencyRate();
        $factor = 10 ** defaultCurrencyDecimalPoints();
        $shown = ($this->cost + $this->extraDiscountAmount) * $rate - $this->extraDiscountAsShown(rate: $rate);

        return round(round($shown * $factor, MONEY_NOISE_DIGITS), 0, PHP_ROUND_HALF_DOWN) / $factor;
    }

    private function extraDiscountAsShown(float $rate): float
    {
        $extraDiscount = $this->extraDiscountAmount * $rate;
        if (!$this->extraDiscountIsAPercentage) {
            return $extraDiscount;
        }

        $isInAMarketsOwnMoney = app(StorefrontCurrency::class)->currencyCodeInForce() !== null;

        return round($extraDiscount, $isInAMarketsOwnMoney ? defaultCurrencyDecimalPoints() : self::PLACES_OF_A_PERCENTAGE_DISCOUNT);
    }
}
