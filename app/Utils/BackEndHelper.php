<?php

namespace App\Utils;

use App\Models\Currency;

class BackEndHelper
{
    /**
     * A figure a seller typed, in the base money every amount is stored in.
     *
     * **THIS DELIBERATELY STILL FAILS WHERE THE STORE HAS NO USABLE RATE, and that is not an oversight.** Its eight callers write the
     * answer straight into a money column -- the two shipping-method costs of each seller API version, a courier's collected cash, and a
     * shop's minimum order and free-delivery thresholds -- and not one of them has a refusal to take. Falling through to the unconverted
     * amount, which is what `Convert::usd()` does with its `?? 1`, would store a figure that is `default_rate` times wrong and say
     * nothing: 375 riyals typed would be stored as 375 base units where 100 was meant. That reading is already written out as the thing to
     * avoid, in {@see \App\Services\WithdrawRequestService::getWithdrawAmountInWalletCurrency()} -- "converting at a 1:1 USD rate
     * because the store has no usable USD row, or at a rate of zero, would move real money at a rate the store does not hold" -- and it is
     * pinned by {@see \Tests\Feature\Wallet\WithdrawBoundaryCharacterizationTest}. A 500 is a worse screen and better books.
     *
     * Giving the eight callers a refusal of their own is the work this wants, and it is a batch with its own wording, not a guard.
     * {@see \Tests\Feature\Money\TheCurrencyConversionHelperAnswersBeforeItDividesTest} records what each unusable world does today so
     * that the asymmetry with `usd_to_currency()` below is deliberate and visible rather than discovered again.
     *
     * WHAT DID CHANGE: the default currency is now read through `getWebConfig()`, as `Convert::usd()`, `Convert::default()`,
     * `currencyConverter()` and `usd_to_currency()` below all read it. This method was the one copy reading the row directly, and that
     * exact divergence -- "the guard through Convert::usd (the default currency as the settings cache has it) and the debit through
     * BackEndHelper::currency_to_usd (the default currency read straight from the row)" -- is the one `WithdrawRequestService` was built to
     * remove, after a withdrawal passed a guard at one rate and was debited at another. Reading it the same way invents no rate.
     */
    public static function currency_to_usd($amount): float|int
    {
        $currency_model = getWebConfig(name: 'currency_model');
        if ($currency_model == 'multi_currency') {
            $default = Currency::find(getWebConfig(name: 'system_default_currency'));
            $usd = Currency::where('code', 'USD')->first()->exchange_rate;
            $rate = $default['exchange_rate'] / $usd;
            $value = floatval($amount) / floatval($rate);
        } else {
            $value = floatval($amount);
        }

        return $value;
    }

    /**
     * A stored amount in the money the operator shows it in: the other direction, and a DISPLAY rather than a write.
     *
     * Reached from two places only, both of them documents -- the admin earning report and the refund summary -- so nothing it answers is
     * stored. That is why it is guarded here where `currency_to_usd()` above is not: `currencyConverter()`, the sibling every storefront
     * price passes through, has carried exactly these guards for a display all along (`app/Utils/currency.php:62`, the identity when the
     * rate is zero), and a report that prints nothing at all is worse than one printing an unconverted figure. The two halves of this file
     * answer differently on purpose, because one writes money and the other prints it.
     *
     * The three readings a missing or nonsense rate used to take, all measured by driving them: no `system_default_currency` row, or a
     * setting naming a currency with no row, raised `Attempt to read property "exchange_rate" on null`; no `USD` row raised the same; and
     * a USD row holding 0 raised `DivisionByZeroError`. Every one of those was a 500 on a document.
     *
     * The session keys are untouched and still written in the same shape, because `usdAmountInDefaultCurrency()`
     * (`app/Utils/currency.php:88-99`) reads `default` and `usd` from the same session.
     */
    public static function usd_to_currency($amount = 0): float
    {
        $currency_model = getWebConfig(name: 'currency_model');
        if ($currency_model == 'multi_currency') {

            if (session()->has('default')) {
                $default = session('default');
            } else {
                $default = Currency::find(getWebConfig(name: 'system_default_currency'))?->exchange_rate ?? 1;
                session()->put('default', $default);
            }

            if (session()->has('usd')) {
                $usd = session('usd');
            } else {
                $usd = Currency::where('code', 'USD')->first()?->exchange_rate ?? 1;
                session()->put('usd', $usd);
            }

            $rate = floatval($usd) == 0.0 ? 0.0 : $default / $usd;
            $value = floatval($rate) == 0.0 ? floatval($amount) : floatval($amount) * floatval($rate);
        } else {
            $value = floatval($amount);
        }

        return round($value, 2);
    }

    public static function set_symbol($amount = 0): string
    {
        $decimal_point_settings = getWebConfig(name: 'decimal_point_settings');
        $position = getWebConfig(name: 'currency_symbol_position') ?? 'left';
        if ($position == 'left') {
            return currency_symbol() . '' . number_format($amount, (!empty($decimal_point_settings) ? $decimal_point_settings: 0));
        }
        return number_format($amount, !empty($decimal_point_settings) ? $decimal_point_settings: 0) . currency_symbol();
    }

    public static function currency_code()
    {
        $currency = Currency::where('id', getWebConfig(name: 'system_default_currency'))->first();
        return $currency->code;
    }

    public static function order_status($status): string
    {
        return match ($status) {
            "pending" => "Pending",
            "confirmed" => "Confirmed",
            "processing" => "Packaging",
            "out_for_delivery" => "Out for Delivery",
            "delivered" => "Delivered",
            "returned" => "Returned",
            "failed" => "Failed to Deliver",
            "canceled" => "Canceled",
            default => '',
        };
    }
}
