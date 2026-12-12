<?php

namespace App\Services\Loyalty;

use App\Utils\Convert;

/**
 * The one place that knows what a loyalty point is worth in wallet money, and the three answers it can give (E-14, finding LF-1).
 *
 * The platform has **two** formulas for the same conversion, and they disagree. For 100 points with `loyalty_point_exchange_rate` set to
 * 100 and the riyal at 3.75 to the dollar, the mobile apps credit 1.00 stored unit -- one dollar, 3.75 riyals -- and the website credits
 * 0.267 -- one riyal. The app pays **3.75 times** what the website pays for the same points, and the factor is the dollar rate of the
 * store's own currency, so it is 3.67 in the Emirates and 0.31 in Kuwait. Both formulas are older than this class; neither is a mistake
 * somebody made, they are two readings of the same setting that were never reconciled.
 *
 * **Which reading is right is the owner's, and this class does not answer it.** What it does is make the answer a one-line change instead
 * of a hunt through four call sites, and make each candidate answer testable before it is adopted:
 *
 *  - {@see AS_EACH_PATH_DOES_TODAY} -- **the default, and what ships**: each path gets the formula it has always used, to the digit. No
 *    customer's credit moves, no test of today's behaviour changes, and the divergence stays visible instead of being resolved by accident.
 *  - {@see ONE_DOLLAR_PER_RATE} -- option A: `rate` points buy one US dollar's worth, which is what the apps pay and what the admin field's
 *    own label promises ("Equivalent Points Needed to Redeem {1 USD in the default currency}"). Adopting it makes the website 3.75× more
 *    generous on a Saudi store.
 *  - {@see ONE_UNIT_IN_FORCE_PER_RATE} -- option B: `rate` points buy one unit of the currency in force, which is what the website pays.
 *    Adopting it makes the apps 3.75× less generous, on money customers have already been shown.
 *
 * Reading `docs/gcc/OPEN-FINANCIAL-DECISIONS.md` section 1 is how the choice is made; nothing here may be switched on without it.
 *
 * There is a THIRD reading, and it is the one a customer is shown rather than paid. The website's loyalty screen quotes what the points
 * the customer is typing are worth, through `Web\UserLoyaltyController::getLoyaltyCurrencyAmount()`, and that quote was its own inline
 * copy of `loyaltyPointToLocalCurrency()`'s MULTI-CURRENCY branch, applied whatever the currency model is. So on a single-currency store
 * the screen quoted 4 SAR for 100 points while the wallet received 1 SAR -- the same 3.75 factor, this time between what a customer is
 * promised and what they get. {@see quoteInTheCurrencyInForce} is now the one place that answers it, and under the default rule it
 * answers exactly what that screen has always shown: no figure a customer reads moves until the owner names a rule.
 *
 * Every formula here divides by `loyalty_point_exchange_rate`, and the admin field that writes it is `nullable`, so an admin who clears
 * it used to make the quote, the website conversion and the API conversion all raise `TypeError: Unsupported operand types: float /
 * string`. {@see pointsPerUnit} is the one place that reads the setting, and a point is worth nothing while the shop has not said what it
 * is worth.
 */
final class WhatAPointIsWorth
{
    /** Each path keeps its own formula: the platform exactly as it runs today. */
    public const AS_EACH_PATH_DOES_TODAY = 'as_each_path_does_today';

    /** Option A: the rate counts points to one US dollar, which is the stored unit. */
    public const ONE_DOLLAR_PER_RATE = 'one_dollar_per_rate';

    /** Option B: the rate counts points to one unit of the currency in force. */
    public const ONE_UNIT_IN_FORCE_PER_RATE = 'one_unit_in_force_per_rate';

    /** The path asking, because while the platform keeps two formulas the answer depends on who is asking. */
    public const WEB = 'web';

    public const API = 'api';

    /** What the configuration says, falling back to today's behaviour for anything it does not recognise: a typo must not move money. */
    public static function rule(): string
    {
        $named = (string) config('gcc.loyalty.point_value');

        return in_array($named, [self::ONE_DOLLAR_PER_RATE, self::ONE_UNIT_IN_FORCE_PER_RATE], true) ? $named : self::AS_EACH_PATH_DOES_TODAY;
    }

    /**
     * The points that buy one unit, or null while the shop has not said: absent, not a number, or zero or less.
     *
     * Every formula below divides by this, as does `loyaltyPointToLocalCurrency()`, and the setting is written by an admin field whose
     * rule is `nullable|numeric|min:1` -- so clearing it stores the empty string, which is not a divisor.
     */
    public static function pointsPerUnit(): ?float
    {
        $rate = getWebConfig(name: 'loyalty_point_exchange_rate');

        return is_numeric($rate) && (float) $rate > 0 ? (float) $rate : null;
    }

    /**
     * What the website's loyalty screen quotes for these points, with its currency symbol, in the currency in force.
     *
     * Under the default rule this is the formula that screen has always used, to the digit, including the session rate it applies whatever
     * the currency model is. Under either named rule it is the credit that rule would pay, shown in the same currency -- so the promise
     * and the payment agree the moment the owner answers section 1.
     */
    public static function quoteInTheCurrencyInForce(float $points): string
    {
        $rate = self::pointsPerUnit();
        if ($rate === null) {
            return (string) setCurrencySymbol(amount: 0, currencyCode: session('currency_code'), type: 'web');
        }

        if (self::rule() === self::AS_EACH_PATH_DOES_TODAY) {
            return (string) setCurrencySymbol(
                amount: ((float) session('currency_exchange_rate') / $rate) * $points,
                currencyCode: session('currency_code'),
                type: 'web',
            );
        }

        return (string) webCurrencyConverter(self::creditFor($points, self::WEB));
    }

    /**
     * The wallet credit these points buy, in the unit the balance is stored in.
     *
     * @param string $path self::WEB or self::API -- which formula the caller has always used
     */
    public static function creditFor(float $points, string $path): float
    {
        $rule = self::rule();

        if ($rule === self::ONE_DOLLAR_PER_RATE) {
            return self::oneDollarPerRate($points);
        }

        if ($rule === self::ONE_UNIT_IN_FORCE_PER_RATE) {
            return self::oneUnitInForcePerRate($points);
        }

        return $path === self::API ? self::oneDollarPerRate($points) : self::oneUnitInForcePerRate($points);
    }

    /**
     * The API's formula: the points over the rate, in dollars, converted to the store's default currency and stored.
     *
     * `Convert::default(1)` is one dollar in the store's currency, so this is "points / rate dollars' worth".
     */
    private static function oneDollarPerRate(float $points): float
    {
        // pointsPerUnit reads it with getWebConfig, so a market with its own rate converts at ITS rate (E-02) and everything else reads
        // the platform's -- and answers null rather than dividing when the shop has not set one.
        $rate = self::pointsPerUnit();

        return $rate === null ? 0.0 : ($points / $rate) * Convert::default(1);
    }

    /** The website's formula: the points over the rate in the currency in force, taken back to the unit the balance is stored in. */
    private static function oneUnitInForcePerRate(float $points): float
    {
        if (self::pointsPerUnit() === null) {
            return 0.0;
        }

        return (float) localToDefaultCurrency(amount: (float) loyaltyPointToLocalCurrency(amount: $points));
    }
}
