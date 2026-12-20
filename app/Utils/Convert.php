<?php

namespace App\Utils;

use App\Models\Currency;
use App\Services\Payments\WhatAPaymentIsWorth;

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
     * The other direction, and NOT a display despite the name: three of its callers write money.
     *
     * `RestAPI/v2/seller/OrderController:353` and `RestAPI/v3/seller/OrderController:608` and `:935` hand what this returns to
     * `CustomerManager::create_loyalty_point_transaction()`, so a credit of points rests on it; `RestAPI/v3/seller/SellerController`
     * converts the shop's two thresholds with it and already asks {@see \App\Services\Money\TheStoresExchangeRate::isUsable()}
     * first. The read below is bare for the same reason `usd()`'s is: see that docblock. The three loyalty credits do NOT yet ask,
     * and that is written down rather than quietly patched, because where their refusal belongs -- refusing an order-status change
     * for want of a rate, or crediting nothing and recording it -- is a decision to make and state, not to guess.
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
        return round($value, 2);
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
