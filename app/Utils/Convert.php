<?php

namespace App\Utils;

use App\Models\Currency;
use App\Services\Payments\WhatAPaymentIsWorth;
use App\Services\Storefront\StorefrontCurrency;

class Convert
{
    /**
     * A figure a seller typed, in the base money this platform stores figures in.
     *
     * THE DEFAULT-CURRENCY READ BELOW IS DELIBERATELY BARE, and so is `default()`'s. Both feed MONEY WRITES -- the seller product
     * and coupon forms, the category shipping cost, a withdrawal, a loyalty credit -- and the identity fallback a display may take
     * is the one thing this family forbids there: converting at an invented rate of 1 stores a figure `default_rate` times wrong
     * in silence, which is what {@see \App\Services\Money\TheStoresExchangeRate} exists to say. The answer is for the CALLER to
     * ask that question and refuse in its own surface's words, as the eight writers of
     * {@see \Tests\Feature\Money\TheConvertUsdWritersAskWhetherTheStoreHoldsARateTest} now do. Do not "tidy" this into
     * `?->exchange_rate ?? 1`: the three display copies in `app/Utils/currency.php` take that shape BECAUSE they only print.
     *
     * The `?? 1` on the USD rate is older than this reading and is left as it is: it is what makes a store with no USD row convert
     * at the default rate rather than raise, and that difference is recorded by
     * {@see \Tests\Feature\Money\TheCurrencyConversionHelperAnswersBeforeItDividesTest}.
     */
    public static function usd($amount): float|int|null
    {
        $currency_model = getWebConfig(name: 'currency_model');
        if ($currency_model == 'multi_currency') {
            $default = Currency::find(getWebConfig(name: 'system_default_currency'));
            $usd = Currency::where('code', 'USD')->first()->exchange_rate ?? 1;
            $rate = $default['exchange_rate'] / $usd;
            $value = floatval($amount) / floatval($rate);
        } else {
            $value = floatval($amount);
        }

        return $value;
    }

    /**
     * A payment a gateway took, in the unit this platform stores money in.
     *
     * The arithmetic lives in App\Services\Payments\WhatAPaymentIsWorth, which holds BOTH readings of it: the one
     * this function has always used -- which for a non-USD default currency answers in that default currency and is
     * therefore `default_rate` times too large, so a 100 riyal wallet top-up stores 100 and reads back as 375 -- and
     * the correction, the exact inverse of the conversion that charged the gateway. The setting ships as today's
     * reading, so nothing here moves until the owner says so: docs/gcc/OPEN-FINANCIAL-DECISIONS.md section 4.
     */
    public static function usdPaymentModule($amount, $currency): float|int|null
    {
        return WhatAPaymentIsWorth::storedUnitsFor(amount: $amount, currency: $currency);
    }

    /**
     * The other direction, and NOT a display despite the name: its callers decide money.
     *
     * Every caller that does now asks {@see \App\Services\Money\TheStoresExchangeRate::isUsable()} first, which is what the read
     * below stays bare for: see `usd()`'s docblock. `RestAPI/v3/seller/SellerController` converts the shop's two thresholds and has
     * asked since the typed-money writers were settled. The three loyalty credits -- seller API v2's and v3's `order_detail_status`
     * and v3's `updateOrderDetails` -- and the refund-request gate in `CustomerManager::countLoyaltyPointForAmount()` ask through
     * {@see \App\Services\Loyalty\WhatPointsAreCountedFrom}, which holds the decision of 2026-12-21: where the store holds no
     * factor, the points are set aside and recorded and the order's own business goes ahead, because at all three delivery sites the
     * books have already moved by the time the conversion is reached. What this function did before that -- a 500 in three of the
     * four unusable stores and 3.75 times the figure meant in the fourth -- is tabulated in that class.
     *
     * Two callers remain that only PRINT: `SellerController::getSellerInfo()`'s two threshold fields. A display that converts at a
     * factor the store does not hold shows a wrong number and writes nothing, and it is reached on every shop-info read, so it is
     * deliberately not refused here.
     */
    public static function default($amount): float|int
    {
        $default = null;

        if (getWebConfig(name: 'currency_model') == 'multi_currency') {
            $default = Currency::find(getWebConfig(name: 'system_default_currency'));
            $usd = Currency::where('code', 'USD')->first()->exchange_rate ?? 1;
            $rate = $default['exchange_rate'] / $usd;
            $value = floatval($amount) * floatval($rate);
        } else {
            $value = floatval($amount);
        }

        return round($value, self::defaultCurrencyDecimals(currency: $default));
    }

    /**
     * How many decimals a figure converted INTO the platform's default currency keeps: that currency's own decimals, and never fewer
     * than the two this has always kept (`axis-d:146`).
     *
     * This function fed a `round($value, 2)` in both currency models, and the figures it feeds are money a caller then WRITES -- the
     * loyalty credit above all. On a platform whose default currency is the riyal that round loses nothing, because the riyal has two
     * decimals and `max(2, 2)` is 2, so every Saudi figure is the figure it was, to the byte. On one whose default currency is the
     * dinar, the rial or the Bahraini dinar it was losing the THIRD decimal -- a tenth of a fils on every unit -- and ISO 4217 gives
     * all three of those currencies three decimals, which is the owner's own rule that each currency's minor unit and decimals are
     * respected.
     *
     * The decimals are read from `gcc.storefronts.currency.decimals`, by the same `decimalsOf()` the commission figure asks, so one
     * table answers this question for the whole platform. The currency ROW is the one `default()` already had to load for its rate in
     * the `multi_currency` branch, so this costs NO query and requires NO table that branch did not already require.
     *
     * **IT IS HANDED NULL IN THE SINGLE-CURRENCY MODEL.** A first draft of this read the
     * currency row at the top of `default()`, outside the branch -- and CI run 51016242698 on MariaDB 11.4.2 answered with
     * `Base table or view not found: pharmacy_testing.currencies` out of `WalletLedgerCharacterizationTest`, because that world builds
     * no `currencies` table and the single-currency branch had never needed one. A local run had missed it: an earlier test in the same
     * process had left the table behind, so the net was green for a reason that had nothing to do with this code. **What that leaves
     * undone:** a SINGLE-currency store whose currency has three decimals still loses the third here, exactly as it always has. And this
     * change carries no switch, though it moves what a loyalty point credits in a three-decimal multi-currency store, which the record
     * of financial decision 1 reserves. Both are to be settled by one setting that ships off; until then this is the crash fix only.
     *
     * The floor of two is deliberate and not a default: a currency the configuration names no decimals for keeps what the platform has
     * always kept, so a market nobody has configured cannot quietly shorten a money figure.
     */
    private static function defaultCurrencyDecimals(?Currency $currency): int
    {
        $code = $currency?->code;

        return is_string($code) && trim($code) !== ''
            ? max(2, app(StorefrontCurrency::class)->decimalsOf(currencyCode: trim($code)))
            : 2;
    }

    public static function bdtTousd($amount): float|int
    {
        $currency_model = getWebConfig(name: 'currency_model');
        if ($currency_model == 'multi_currency') {
            $bdt = Currency::where(['code' => 'BDT'])->first()->exchange_rate ?? 1;
            $usd = Currency::where('code', 'USD')->first()->exchange_rate ?? 1;
            $rate = $bdt / $usd;
            $value = floatval($amount) / floatval($rate);
        } else {
            $value = floatval($amount);
        }

        return $value;
    }

    public static function usdTobdt($amount)
    {
        $currency_model = getWebConfig(name: 'currency_model');
        if ($currency_model == 'multi_currency') {
            $bdt = Currency::where(['code' => 'BDT'])->first()->exchange_rate ?? 1;
            $usd = Currency::where('code', 'USD')->first()->exchange_rate ?? 1;
            $rate = $usd / $bdt;
            $value = floatval($amount) / floatval($rate);
        } else {
            $value = floatval($amount);
        }

        return $value;
    }

    public static function usdTomyr($amount)
    {
        $currency_model = getWebConfig(name: 'currency_model');
        if ($currency_model == 'multi_currency') {
            $myr = Currency::where(['code' => 'MYR'])->first()->exchange_rate ?? 1;
            $usd = Currency::where('code', 'USD')->first()->exchange_rate ?? 1;
            $rate = $usd / $myr;
            $value = floatval($amount) / floatval($rate);
        } else {
            $value = floatval($amount);
        }

        return $value;
    }

    public static function usdTozar($amount): float|int
    {
        $currency_model = getWebConfig(name: 'currency_model');
        if ($currency_model == 'multi_currency') {
            $zar = Currency::where(['code' => 'ZAR'])->first()->exchange_rate ?? 1;
            $usd = Currency::where('code', 'USD')->first()->exchange_rate ?? 1;
            $rate = $usd / $zar;
            $value = floatval($amount) / floatval($rate);
        } else {
            $value = floatval($amount);
        }

        return $value;
    }

    public static function usdToinr($amount): float|int
    {
        $currency_model = getWebConfig(name: 'currency_model');
        if ($currency_model == 'multi_currency') {
            $inr = Currency::where(['code' => 'INR'])->first()->exchange_rate ?? 1;
            $usd = Currency::where('code', 'USD')->first()->exchange_rate ?? 1;
            $rate = $usd / $inr;
            $value = floatval($amount) / floatval($rate);
        } else {
            $value = floatval($amount);
        }

        return $value;
    }

    public static function usdToegp($amount): float|int
    {
        $currency_model = getWebConfig(name: 'currency_model');
        if ($currency_model == 'multi_currency') {
            $egp = Currency::where(['code' => 'EGP'])->first()->exchange_rate ?? 1;
            $usd = Currency::where('code', 'USD')->first()->exchange_rate ?? 1;
            $rate = $usd / $egp;
            $value = floatval($amount) / floatval($rate);
        } else {
            $value = floatval($amount);
        }

        return $value;
    }
}
