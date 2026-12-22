<?php

namespace App\Utils;

use App\Models\Currency;
use App\Services\Money\HowManyDecimalsAConversionKeeps;
use App\Services\Payments\WhatAPaymentIsWorth;

/**
 * An amount on its way into the unit this platform stores amounts in, and back out of it.
 *
 * THE STORED UNIT IS THE STORE'S OWN AND NOT THE DOLLAR (financial decision 4; d:144). In the `single_currency` model it is the default currency,
 * and for a storefront that trades in its own currency it is that one, so nothing is converted. In the `multi_currency` model it is the unit the
 * rates are quoted against: the `USD` row where the store holds one, and the currency whose rate is 1 where it does not. An order and
 * its rows record the currency their amounts are counted in.
 */
class Convert
{
    /**
     * A figure typed in the store's default currency, in the unit amounts are stored in.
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
    public static function toStoredUnits($amount): float|int|null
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
     * What {@see toStoredUnits()} was called while the stored unit was taken for the dollar. The code that calls it by this name keeps it, and
     * {@see \Tests\Unit\Architecture\NoNewCallCallsTheStoredUnitADollarTest} lets no other join.
     */
    public static function usd($amount): float|int|null
    {
        return self::toStoredUnits(amount: $amount);
    }

    /**
     * What {@see WhatAPaymentIsWorth::storedUnitsFor()} was called while the stored unit was taken for the dollar: a payment a gateway took, in the
     * unit amounts are stored in. Which of the two readings of it is in force is that class's own setting. A path that MOVES money with the answer
     * asks {@see WhatAPaymentIsWorth::storedUnitsWhereMoneyMoves()}, and no new code calls either by this name.
     */
    public static function usdPaymentModule($amount, $currency): float|int|null
    {
        return WhatAPaymentIsWorth::storedUnitsFor(amount: $amount, currency: $currency);
    }

    /**
     * The other direction, and NOT a display despite the name: its callers decide money.
     *
     * Every caller that does now asks {@see \App\Services\Money\TheStoresExchangeRate::isUsable()} first, which is what the read
     * below stays bare for: see `toStoredUnits()`'s docblock. `RestAPI/v3/seller/SellerController` converts the shop's two thresholds and has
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
     *
     * How many decimals the answer keeps is {@see HowManyDecimalsAConversionKeeps}, a setting: two for every currency as it ships, or the
     * default currency's own.
     */
    public static function default($amount): float|int
    {
        $currency_model = getWebConfig(name: 'currency_model');
        if ($currency_model == 'multi_currency') {
            $default = Currency::find(getWebConfig(name: 'system_default_currency'));
            $usd = Currency::where('code', 'USD')->first()->exchange_rate ?? 1;
            $rate = $default['exchange_rate'] / $usd;
            $value = floatval($amount) * floatval($rate);
        } else {
            $value = floatval($amount);
        }
        return round($value, HowManyDecimalsAConversionKeeps::forTheDefaultCurrency());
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
