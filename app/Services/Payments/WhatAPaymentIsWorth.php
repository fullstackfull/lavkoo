<?php

namespace App\Services\Payments;

use App\Exceptions\PaymentConversionNotSettledException;
use App\Models\Currency;
use Illuminate\Support\Facades\Log;

/**
 * What a payment a gateway took in some currency is worth in the unit this platform STORES money in (E-V1, finding
 * "a 100 riyal top-up reads back as 375").
 *
 * The stored unit is the one the rates are quoted against, which under `multi_currency` is the currency of the `USD` row and in every
 * other store is the store's own: `usdToDefaultCurrency()` multiplies a stored figure by `default_rate / usd_rate` to
 * show it, and `usdToAnotherCurrencyConverter()` multiplies it by `code_rate / usd_rate` to charge it. The inverse of
 * both is therefore `amount * usd_rate / rate_of_the_currency_paid`, and that is the one arithmetic every other
 * conversion on the platform agrees with.
 *
 * `Convert::usdPaymentModule()` does not do that. For a non-USD default currency it converts the payment into the
 * DEFAULT currency and stops, so its answer is `default_rate` times the stored figure -- 3.75 times, on a Saudi store.
 * Measured end to end in `tests/Feature/Wallet/ATopUpCreditsWhatWasPaidTest.php` and
 * `tests/Feature/Payments/WhatAPaymentIsWorthTest.php`: under `multi_currency` with the riyal at 3.75, a customer who
 * pays 100 riyals into the wallet has 100 stored where 26.67 is what 100 riyals is worth, and every screen that puts a
 * stored figure back into riyals then shows 375. The customer paid 100 and the account reads 375.
 *
 * **Which figure is right was not a coding decision and this class did not take it.** It was taken on 2026-12-20, and the
 * correction is what ships:
 *
 *  - {@see THE_RATE_OF_THE_CURRENCY_PAID} -- **the default since 2026-12-20**: `amount * usd_rate / rate_paid`, the exact
 *    inverse of the conversion that charged the gateway. On a Saudi store a 100 riyal top-up stores 26.67 and reads back
 *    as 100.
 *  - {@see AS_TODAY} -- `usdPaymentModule`'s own arithmetic, branch for branch, returning the same digits for every input.
 *    Still reachable, and under `multi_currency` a money path then refuses rather than store it.
 *
 * Adopting it changed nothing on this platform as it is configured. Every market is single-currency, where
 * {@see storedUnitsFor()} returns the amount before it consults the setting at all, so the two readings are the same
 * identity to the digit and no Saudi customer's account moves by a halala. What it did change is the state a
 * `multi_currency` non-dollar store was left in: a wallet top-up there was refused outright rather than credited at a
 * figure nobody had decided, and the refusal was a holding state and not an answer. One thing is deliberately NOT done,
 * because it is production data: a platform that has already run `multi_currency` holds balances written at the old
 * reading, and nothing here restates them. `docs/gcc/DECISIONS.md` is the record; reverse it with
 * `GCC_WHAT_A_PAYMENT_IS_WORTH=as_today`.
 *
 * The guard did not go away with the decision. Where the setting names the old reading, a figure the two readings disagree
 * about still does not reach a wallet, a ledger row or a gateway: a path that MOVES money asks through
 * {@see storedUnitsWhereMoneyMoves()}, which refuses instead of answering, loudly and with both readings in the log. So
 * there is no value of this setting under which a disagreed figure moves money -- one names the figure, the other refuses
 * it. Reading the catalogue is not a money path and keeps the plain {@see storedUnitsFor()}: a price-range bound that
 * misreads shows the wrong products and moves nothing. And a credit whose conversion finds no rate is refused under
 * every value of the setting ({@see assertTheCurrencyPaidHasARate()}), because neither reading has a figure for it. Proven in
 * {@see \Tests\Feature\Payments\NoMoneyMovesAtAnUndecidedFigureTest}.
 */
final class WhatAPaymentIsWorth
{
    /** `Convert::usdPaymentModule`'s own arithmetic, as the platform ran before 2026-12-20. Reachable; no longer the default. */
    public const AS_TODAY = 'as_today';

    /** The correction, and the default since 2026-12-20: the payment at the rate of the currency it was taken in, which is what charged it. */
    public const THE_RATE_OF_THE_CURRENCY_PAID = 'the_rate_of_the_currency_paid';

    /**
     * What the configuration says, falling back to the OLD reading for anything it does not recognise.
     *
     * That fallback did not move when the default did, and that is the point: under `multi_currency` the old reading is refused by
     * {@see storedUnitsWhereMoneyMoves()}, so a typo lands on the refusal rather than on either figure. A mistyped setting must not
     * move money, and it must not quietly carry a decision either.
     */
    public static function rule(): string
    {
        $named = (string) config('gcc.payments.what_a_payment_is_worth');

        return $named === self::THE_RATE_OF_THE_CURRENCY_PAID ? $named : self::AS_TODAY;
    }

    /**
     * The same figure, for a path that is about to MOVE money with it -- a wallet credit, a ledger row, an amount handed to a
     * gateway -- and a refusal instead of a figure the two readings disagree about.
     *
     * The disagreement is not a rounding question: today's reading is `default_rate` times the correction, which on a Saudi
     * store is 3.75 times. Storing either figure takes the decision that only the owner can take, so while the setting still
     * says {@see AS_TODAY} and the two readings differ, this answers nothing and the money path stops. The refusal is loud --
     * the log carries both readings, the amount, the currency and the path -- and it is closed: nothing is written, nothing is
     * charged, and the payment it refused stays creditable once the reading is settled.
     *
     * Three configurations pass through untouched, and they are every configuration this platform runs in today:
     *
     *  - `single_currency`, where {@see storedUnitsFor()} converts nothing and the two readings are the same identity;
     *  - a payment taken in dollars, or a store whose default currency IS the dollar, where the readings agree arithmetically;
     *  - the setting switched to {@see THE_RATE_OF_THE_CURRENCY_PAID}, which IS the owner taking the decision.
     *
     * @param string $path where the money would have moved, for the log and the refusal
     * @throws PaymentConversionNotSettledException
     */
    public static function storedUnitsWhereMoneyMoves(float|int|string|null $amount, ?string $currency, string $path): float|int|null
    {
        $worth = self::storedUnitsFor(amount: $amount, currency: $currency);

        if (self::rule() !== self::AS_TODAY || getWebConfig(name: 'currency_model') != 'multi_currency') {
            return $worth;
        }

        $correction = (float) self::atTheRateOfTheCurrencyPaid($amount, strtoupper(trim((string) $currency)));

        if (self::theSameFigure((float) $worth, $correction)) {
            return $worth;
        }

        Log::critical('payments.stored_unit_is_not_settled', [
            'path' => $path,
            'amount' => (float) $amount,
            'currency' => strtoupper(trim((string) $currency)),
            self::AS_TODAY => (float) $worth,
            self::THE_RATE_OF_THE_CURRENCY_PAID => $correction,
        ]);

        throw new PaymentConversionNotSettledException(
            path: $path,
            amount: (float) $amount,
            currencyCode: strtoupper(trim((string) $currency)),
            asToday: (float) $worth,
            atTheRateOfTheCurrencyPaid: $correction,
        );
    }

    /**
     * Refuses a figure that is about to be CREDITED when there is no rate to read it by (axis-d:811).
     *
     * The conversion reads two rates, the one of the currency paid and the one of the dollar, and a figure made without either of them is a guess: a
     * missing rate is read as 1, and one of nothing makes the credit nothing. No figure can be given for such a payment, so none is, and the payment
     * stays creditable until the rate is back ({@see HookOfASettledPayment}). A payment in dollars is kept as it was paid and reads neither. Only a
     * credit asks this. A start is judged by what it was judged by before, and a store that keeps one currency converts nothing and has no rate to miss.
     *
     * @throws PaymentConversionNotSettledException
     */
    public static function assertTheCurrencyPaidHasARate(float|int|string|null $amount, ?string $currency, string $path): void
    {
        $currency = strtoupper(trim((string) $currency));
        $withoutARate = getWebConfig(name: 'currency_model') == 'multi_currency' ? self::currencyWithoutARate(paidIn: $currency) : null;
        if ($withoutARate === null) {
            return;
        }

        Log::critical('payments.currency_paid_has_no_rate', [
            'path' => $path, 'amount' => (float) $amount, 'currency' => $currency, 'without_a_rate' => $withoutARate,
        ]);

        throw PaymentConversionNotSettledException::forTheRateIsMissing(
            path: $path,
            amount: (float) $amount,
            currencyCode: $currency,
            currencyWithoutARate: $withoutARate,
        );
    }

    /**
     * Whether a payment that was refused a figure once may be asked for one again.
     *
     * A store that converts is asked for its rates by the credit itself. A store that keeps one currency takes every figure as its own, which is right of
     * a payment in that currency and of no other: a store that changes its currency model does not make a sum of another currency a sum of its own.
     */
    public static function mayBeAskedAgainFor(?string $currency): bool
    {
        $currency = strtoupper(trim((string) $currency));

        return getWebConfig(name: 'currency_model') == 'multi_currency'
            || ($currency !== '' && $currency === strtoupper(trim(CheckoutCurrency::platformDefault())));
    }

    /** The first currency the conversion of such a payment reads a rate of and finds none, or null where it has every rate it needs. */
    private static function currencyWithoutARate(string $paidIn): ?string
    {
        foreach ($paidIn === 'USD' ? [] : [$paidIn, 'USD'] as $code) {
            if (floatval(Currency::where(['code' => $code])->first()?->exchange_rate) <= 0) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Whether two readings of one payment are the same figure.
     *
     * Relative, because the readings are reached by different divisions and a large amount carries its float noise in
     * proportion: an absolute tolerance would call 12,345.67 a disagreement on the last bit. Money noise is
     * {@see MONEY_NOISE_DIGITS} digits, the depth the rest of the platform already treats as the same figure.
     */
    private static function theSameFigure(float $one, float $other): bool
    {
        return abs($one - $other) <= pow(10, -MONEY_NOISE_DIGITS) * max(1.0, abs($one));
    }

    /**
     * The payment in the unit a balance and a price are stored in.
     *
     * @param float|int|string|null $amount the figure the gateway took
     * @param string|null $currency the code it took it in
     */
    public static function storedUnitsFor(float|int|string|null $amount, ?string $currency): float|int|null
    {
        $currency = strtoupper(trim((string) $currency));

        if (getWebConfig(name: 'currency_model') != 'multi_currency') {
            return floatval($amount);
        }

        return self::rule() === self::THE_RATE_OF_THE_CURRENCY_PAID
            ? self::atTheRateOfTheCurrencyPaid($amount, $currency)
            : self::asTheModuleHasAlwaysDoneIt($amount, $currency);
    }

    /**
     * The correction. One expression, and it is the inverse of `usdToAnotherCurrencyConverter()`, which is the function
     * that turned the stored figure into the amount the gateway was asked for in the first place.
     *
     * A code the currency table does not carry is read at the module's own fallback of a rate of 1, which is the dollar's and no figure for what such a
     * payment is worth. It keeps a price filter and a start from dividing by zero; a credit never reaches it, because it asks
     * {@see assertTheCurrencyPaidHasARate()} first.
     */
    private static function atTheRateOfTheCurrencyPaid(float|int|string|null $amount, string $currency): float|int
    {
        $usdRate = floatval(Currency::where(['code' => 'USD'])->first()->exchange_rate ?? 1);
        $paidRate = floatval(Currency::where(['code' => $currency])->first()->exchange_rate ?? 1);

        if ($paidRate == 0.0) {
            return floatval($amount);
        }

        return floatval($amount) * $usdRate / $paidRate;
    }

    /**
     * `Convert::usdPaymentModule`'s body as it stood, moved here unchanged so that the default is provably the same
     * platform. The `>=` / `<=` pairs look redundant and are not quite -- they are how the function has always decided
     * which way round to divide -- so they are kept rather than simplified: this branch is a record of behaviour, not
     * code to improve.
     */
    private static function asTheModuleHasAlwaysDoneIt(float|int|string|null $amount, string $currency): float|int|null
    {
        if ($currency == 'USD') {
            return floatval($amount);
        }

        $default = Currency::find(getWebConfig(name: 'system_default_currency'));
        $currentCurrency = Currency::where(['code' => $currency])->first()->exchange_rate ?? 1;

        if ($default['code'] == 'USD') {
            return floatval($amount) / $currentCurrency;
        }
        $rate = $default['exchange_rate'] >= $currentCurrency ? ($default['exchange_rate'] / $currentCurrency) : ($currentCurrency / $default['exchange_rate']);
        $defaultAmount = $default['exchange_rate'] <= $currentCurrency ? floatval($amount) / floatval($rate) : floatval($amount) * floatval($rate);
        $usdRate = Currency::where(['code' => 'USD'])->first()->exchange_rate;

        return floatval($default['exchange_rate']) >= floatval($usdRate) ? floatval($defaultAmount) * floatval($usdRate) : floatval($defaultAmount) / floatval($usdRate);
    }
}
