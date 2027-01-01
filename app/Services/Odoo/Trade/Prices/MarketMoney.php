<?php

namespace App\Services\Odoo\Trade\Prices;

use App\Models\Product;
use App\Models\StockClearanceProduct;
use App\Services\Catalog\PriceInItsProductsMoney;
use App\Services\Money\DecimalAmount;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Carbon;

/** Prices of the shop as decimal text in the money of their market. Nothing is converted for Odoo: a list in another currency is another market's list. */
final readonly class MarketMoney
{
    private const PERCENT = ['percent', 'percentage'];

    private const WORKED_OUT_WITH = 12;

    public function __construct(private StorefrontCurrency $currency)
    {
    }

    /** The currency the market of the scope sells in; null where a visitor picks one, and then no price can be compared. */
    public function currencyOf(OdooScope $scope): ?string
    {
        $code = $scope->storefrontCountry === '' ? null : $this->currency->currencyOfSales($scope->storefrontCountry)?->code;

        return $code === null || $code === '' ? null : strtoupper($code);
    }

    /** What a stored amount is in the money of the product. */
    public function shown(Product $product, string $stored, string $currency): ?string
    {
        return $stored === '' ? null : $this->rounded(amount: (string) DecimalAmount::canonical(PriceInItsProductsMoney::shown(product: $product, stored: $stored)), currency: $currency);
    }

    /** What the product costs after the discount that stands on it without an end. */
    public function afterItsDiscount(Product $product, string $price, string $currency): string
    {
        $discount = (string) DecimalAmount::canonical($product->discount);
        if (in_array($product->discount_type, self::PERCENT, true)) {
            return $this->less(price: $price, percent: $discount, currency: $currency);
        }

        return $this->notBelowZero(bcsub($price, (string) $this->shown(product: $product, stored: $discount, currency: $currency), self::WORKED_OUT_WITH), $currency);
    }

    public function hasADiscount(Product $product): bool
    {
        return bccomp((string) (DecimalAmount::canonical($product->discount) ?? '0'), '0', self::WORKED_OUT_WITH) === 1;
    }

    /**
     * The clearance the product is in, with its days: it takes the place of the discount. One that is open only at some hours of the day has no words in a price list.
     *
     * @return array{price: string, from: Carbon, until: Carbon}|null
     */
    public function clearance(Product $product, string $price, string $currency): ?array
    {
        $row = StockClearanceProduct::with('setup')->where(['product_id' => $product->id, 'is_active' => 1])->first();
        $setup = $row?->setup;
        if ($setup === null || !$setup->is_active || $setup->offer_active_time !== 'always' || $setup->duration_start_date === null || $setup->duration_end_date === null) {
            return null;
        }
        $amount = (string) DecimalAmount::canonical($row->discount_amount);
        $until = Carbon::parse($setup->duration_end_date)->endOfDay();

        return $until->isPast() ? null : [
            'price' => in_array($row->discount_type, self::PERCENT, true)
                ? $this->less(price: $price, percent: $amount, currency: $currency)
                : $this->notBelowZero(bcsub($price, (string) $this->shown(product: $product, stored: $amount, currency: $currency), self::WORKED_OUT_WITH), $currency),
            'from' => Carbon::parse($setup->duration_start_date)->startOfDay(),
            'until' => $until,
        ];
    }

    /** Half a coin goes up, as on the page. */
    public function rounded(string $amount, string $currency): string
    {
        $decimals = $this->currency->decimalsOf($currency);
        $half = '0.' . str_repeat('0', $decimals) . '5';

        return (string) DecimalAmount::canonical(bcadd($amount, $half, $decimals));
    }

    /** Whether the currency has a coin small enough for the amount. */
    public function canSay(string $amount, string $currency): bool
    {
        return bccomp(bcadd($amount, '0', $this->currency->decimalsOf($currency)), $amount, self::WORKED_OUT_WITH) === 0;
    }

    private function less(string $price, string $percent, string $currency): string
    {
        return $this->notBelowZero(bcsub($price, bcdiv(bcmul($price, $percent, self::WORKED_OUT_WITH), '100', self::WORKED_OUT_WITH), self::WORKED_OUT_WITH), $currency);
    }

    private function notBelowZero(string $amount, string $currency): string
    {
        return bccomp($amount, '0', self::WORKED_OUT_WITH) === 1 ? $this->rounded(amount: $amount, currency: $currency) : '0';
    }
}
