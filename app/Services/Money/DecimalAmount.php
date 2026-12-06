<?php

namespace App\Services\Money;

/**
 * Is one amount the same money as another, compared as exact decimal text?
 *
 * ## Why this exists
 *
 * A money column read back from the database and the same amount arriving in a request are the same money written
 * differently. A `DECIMAL(16,2)` answers `"50.50"`, a `DECIMAL(40,20)` answers `"50.50000000000000000000"`, SQLite —
 * which declares no scale — answers `50.5`, and a form posts whatever the page rendered. Comparing any two of those
 * with `===` is true only by coincidence, and the coincidence breaks when a column's precision changes, when a cast
 * is added, or when the suite moves engine. That was RF-07.
 *
 * ## The rule, as the owner settled it on 2026-11-30 (Option A)
 *
 * Exact decimal comparison with **no rounding at all**. `50.5` and `50.50` are one amount; `1.234` and `1.235` are
 * two. There is no "store's decimals" in it, because that is two for SAR and AED and **three for KWD**, and a rule
 * rounded to two would call a Kuwaiti fils noise. `App\Services\MyFatoorah\Money::equal()` rounds to the smallest
 * coin the currency it is given has -- the halala for a riyal, and the fils for a dinar once its own switch is on --
 * because that is what the gateway settles in; it is deliberately not reused here, and this class rounds nothing.
 *
 * **Nothing is coerced to zero.** `null`, an empty string and anything that is not a decimal number are not amounts,
 * and an amount that is not an amount is not equal to anything — including `0`. A caller that wants to know whether
 * it holds a usable amount at all asks {@see isAmount()}.
 *
 * ## Floats, and why the text is preferred
 *
 * A float is not a decimal. `sprintf('%.20F', 1.234)` is `1.23399999999999998579`, so the first version of this
 * class compared that against the text `"1.234"` and called them different money — the bug the owner caught.
 *
 * A float is therefore rendered by its **shortest round-trip decimal**, which is what PHP's `json_encode` gives
 * under `serialize_precision=-1`: `1.234` for the float nearest 1.234, and `0.30000000000000004` for `0.1 + 0.2`,
 * which is honest rather than tidy — those really are different money, and a comparison that hid it would be the
 * old bug wearing a different coat.
 *
 * Callers should still pass the **original decimal text** on both sides wherever they have it: for a stored column
 * that is `$model->getRawOriginal('column')`, which is the text the driver returned and is unaffected by any cast on
 * the model. A float survives this class correctly, but only the text is exact by construction.
 *
 * ## What it is not
 *
 * It is not a concurrency guard. Where two submissions of one screen must pay once, the guard is the conditional
 * UPDATE that claims the amount ({@see \App\Services\Refund\RefundClaims}), which compares in SQL and is numeric by
 * nature. This answers only "is the amount in front of this operator the amount the record holds".
 */
final class DecimalAmount
{
    /** Optional sign, then digits with at most one decimal point. No exponent: a money amount in scientific notation is not one. */
    private const DECIMAL = '/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/';

    /**
     * Are both of these the same amount of money?
     *
     * False when either side is not an amount at all. That is deliberate: `null` is the absence of a figure, not a
     * zero, and treating it as one would let a missing value match an empty wallet.
     */
    public static function same(string|float|int|null $left, string|float|int|null $right): bool
    {
        $leftText = self::decimalTextOf($left);
        $rightText = self::decimalTextOf($right);

        return $leftText !== null && $rightText !== null && $leftText === $rightText;
    }

    /** Is this a decimal amount at all? `null`, `''`, `'abc'`, `'1e5'` and a non-finite float are not. */
    public static function isAmount(string|float|int|null $amount): bool
    {
        return self::decimalTextOf($amount) !== null;
    }

    /**
     * The amount as canonical decimal text, or null when it is not an amount.
     *
     * Canonical means: one optional leading `-`, no leading zeros beyond a single `0`, no trailing zeros in the
     * fraction, no bare `.`, and `0` for every spelling of zero including `-0.00`.
     */
    public static function canonical(string|float|int|null $amount): ?string
    {
        return self::decimalTextOf($amount);
    }

    private static function decimalTextOf(string|float|int|null $amount): ?string
    {
        if ($amount === null) {
            return null;
        }

        if (is_float($amount)) {
            if (!is_finite($amount)) {
                return null;
            }
            // The shortest decimal that round-trips to this float, under serialize_precision=-1. NOT sprintf('%.20F'),
            // which prints the float's full binary expansion and makes 1.234 read as 1.23399999999999998579.
            $amount = json_encode($amount);
            if (!is_string($amount)) {
                return null;
            }
        }

        $text = is_int($amount) ? (string) $amount : trim((string) $amount);

        if (preg_match(self::DECIMAL, $text) !== 1) {
            return null;
        }

        $negative = $text[0] === '-';
        $text = ltrim($text, '+-');

        [$whole, $fraction] = str_contains($text, '.') ? explode('.', $text, 2) : [$text, ''];
        $whole = ltrim($whole, '0');
        $fraction = rtrim($fraction, '0');

        if ($whole === '' && $fraction === '') {
            return '0';
        }

        return ($negative ? '-' : '') . ($whole === '' ? '0' : $whole) . ($fraction === '' ? '' : '.' . $fraction);
    }
}
