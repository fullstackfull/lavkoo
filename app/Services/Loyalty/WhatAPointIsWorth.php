<?php

namespace App\Services\Loyalty;

use App\Services\Customer\WalletPosting;
use App\Services\Storefront\StorefrontCurrency;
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
 * answers exactly what that screen has always shown: no figure a customer reads moves until the owner names a rule. The legend printed
 * beside the box has a figure of its own under that default, and {@see legendInTheCurrencyInForce} is the one place that answers it.
 *
 * **None of that is a question in a country that sells in money of its own.** Its rate is points for ONE UNIT OF THAT MONEY, its wallet is kept in
 * it, and there is no dollar between the two: 100 points at 50 to a dinar are two dinars on the website, in the app and in the wallet, under any
 * rule named here ({@see inTheMarketsOwnMoney}; e:49, j:427). The website had divided once more by the dinar's rate and paid 6.51.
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

    /** What these points are worth where the country being served has money of its own, in that money; null everywhere else, where a rule above decides. */
    public static function inTheMarketsOwnMoney(float $points): ?float
    {
        return app(StorefrontCurrency::class)->currencyCodeInForce() === null ? null : self::pointsOverTheRate($points);
    }

    /** Whether the page's promise is worked out by a formula of its own, which is only while no rule is named and the money is the platform's. */
    private static function promisesByAFormulaOfItsOwn(): bool
    {
        return self::rule() === self::AS_EACH_PATH_DOES_TODAY && app(StorefrontCurrency::class)->currencyCodeInForce() === null;
    }

    /**
     * What the website's loyalty screen quotes for these points, with its currency symbol, in the currency in force.
     *
     * Under the default rule this is the formula that screen has always used, to the digit, including the session rate it applies whatever
     * the currency model is. Under either named rule it is the credit the website's own conversion writes into the wallet, shown in the
     * same currency -- so the promise and the payment agree the moment the owner answers section 1.
     *
     * The credit is read off the posting and not off {@see creditFor()}, which answers in the store's own currency: what is shown is
     * converted from the stored unit, so in a store of several currencies a figure that had not been stored yet was multiplied by the rate
     * once too often, and 100 points worth a dollar were quoted at 14.06 riyals while the wallet received 3.75.
     */
    public static function quoteInTheCurrencyInForce(float $points): string
    {
        $rate = self::pointsPerUnit();
        if ($rate === null) {
            return (string) setCurrencySymbol(amount: 0, currencyCode: session('currency_code'), type: 'web');
        }

        if (self::promisesByAFormulaOfItsOwn()) {
            return (string) setCurrencySymbol(
                amount: ((float) session('currency_exchange_rate') / $rate) * $points,
                currencyCode: session('currency_code'),
                type: 'web',
            );
        }

        return (string) webCurrencyConverter(WalletPosting::loyaltyPointsConvertedOnTheWeb(points: $points)->credit);
    }

    /**
     * What the loyalty page's legend says these points are worth: `{rate} point = {money}`, beside the box, with its currency symbol.
     *
     * Under either named rule it is {@see quoteInTheCurrencyInForce()}, so the page has one promise and the wallet pays it. Under the
     * default rule it keeps the display helper's figure, which is the one the page has always printed: on a store of one currency that is
     * not the quote's, and which of the two is right is what naming a rule answers.
     */
    public static function legendInTheCurrencyInForce(float $points): string
    {
        return self::promisesByAFormulaOfItsOwn()
            ? loyaltyPointToLocalCurrency(amount: $points, type: 'web')
            : self::quoteInTheCurrencyInForce(points: $points);
    }

    /**
     * What these points are worth in the unit the balance is stored in, or null where the rule in force names no figure in that unit.
     *
     * Only {@see ONE_DOLLAR_PER_RATE} names one: the stored unit is the dollar, so the points over the rate are the stored figure and there
     * is nothing left to convert. {@see ONE_UNIT_IN_FORCE_PER_RATE} counts in the money in force, which is not the stored unit until the
     * wallet's writer has divided it. And while each path keeps its own formula, the apps' takes the dollar into the store's money at the
     * rate as the currency's own places round it -- 3.67 for a dirham at 3.6725, which pays 333 points 3.3277 and not 3.33 -- so naming
     * the figure before that step would change what the path pays, which is what this rule promises not to do.
     */
    public static function storedFigureOf(float $points): ?float
    {
        return self::rule() === self::ONE_DOLLAR_PER_RATE ? self::pointsOverTheRate($points) : null;
    }

    /**
     * Dollars in the store's own currency, at the rate as that currency's places round it: the step the apps' formula has always taken.
     *
     * Nothing is nothing in any currency, so a shop that has not said what a point is worth is not asked for a rate either.
     */
    public static function dollarsInTheStoresMoney(float $dollars): float
    {
        return $dollars === 0.0 ? 0.0 : $dollars * Convert::default(1);
    }

    /**
     * What these points are worth in the store's own currency, which the wallet's writer divides by the rate to reach the stored unit.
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

    /** The API's formula: the points over the rate, in dollars, converted to the store's default currency. */
    private static function oneDollarPerRate(float $points): float
    {
        return self::dollarsInTheStoresMoney(self::pointsOverTheRate($points));
    }

    private static function pointsOverTheRate(float $points): float
    {
        // pointsPerUnit reads it with getWebConfig, so a market with its own rate converts at ITS rate (E-02) and everything else reads
        // the platform's -- and answers null rather than dividing when the shop has not set one.
        $rate = self::pointsPerUnit();

        return $rate === null ? 0.0 : $points / $rate;
    }

    /** The website's formula: the points over the rate in the currency in force, taken back to the store's default currency. */
    private static function oneUnitInForcePerRate(float $points): float
    {
        if (self::pointsPerUnit() === null) {
            return 0.0;
        }

        return (float) localToDefaultCurrency(amount: (float) loyaltyPointToLocalCurrency(amount: $points));
    }
}
