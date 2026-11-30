<?php

namespace App\Services\Money;

/**
 * Is one amount the same money as another, whatever each one's representation?
 *
 * ## Why this exists
 *
 * A money column read back from the database and the same amount arriving in a request are the same money written
 * differently. A `DECIMAL(16,2)` answers `"50.50"`, a `DECIMAL(40,20)` answers `"50.50000000000000000000"`, SQLite —
 * which declares no scale at all — answers `50.5`, a cast model attribute answers the float `50.5`, and an HTML form
 * posts whatever the page rendered. Comparing any two of those with `===` is true only by coincidence, and the
 * coincidence breaks when a column's precision changes, when a cast is added, or when the suite moves engine.
 *
 * ## Why not the two helpers already here
 *
 * `App\Services\MyFatoorah\Money::equal()` is exact to the **halala** — two decimals — because that is what the
 * gateway settles in. This platform is not two-decimal: the Kuwaiti dinar has three, so an amount check rounded to
 * two would call 1.234 and 1.235 KWD the same money. And `==` on floats is what that class's own docblock rules out,
 * for the reason it gives: the same amount from two sources is not reliably the same float.
 *
 * So the comparison here converts to no float and assumes no scale. Both sides are normalised as decimal TEXT —
 * trailing zeros of the fraction dropped, nothing else touched — and compared exactly. `"50.50"`, `"50.5"`,
 * `"50.500"` and the float `50.5` are one amount; `"50.50"` and `"50.51"` are two.
 *
 * ## What it is not
 *
 * It is not a concurrency guard. Where two submissions of one screen must pay once, the guard is the conditional
 * UPDATE that claims the amount ({@see \App\Services\Refund\RefundClaims}), which compares in SQL and is numeric by
 * nature. This answers only "is the amount in front of this operator the amount the record holds".
 */
final class DecimalAmount
{
    public static function same(string|float|int|null $left, string|float|int|null $right): bool
    {
        return self::normalised($left) === self::normalised($right);
    }

    /**
     * The amount as canonical decimal text.
     *
     * A float is rendered with enough precision to keep every digit money carries, rather than through the default
     * precision that would turn a large amount into scientific notation. Everything else is read as the text it
     * already is, so a `DECIMAL(40,20)` keeps all twenty of its digits on the way in and loses only the zeros that
     * mean nothing.
     */
    private static function normalised(string|float|int|null $amount): string
    {
        if ($amount === null) {
            return '0';
        }

        $text = is_float($amount) ? rtrim(rtrim(sprintf('%.20F', $amount), '0'), '.') : trim((string) $amount);

        if ($text === '' || $text === '-' || $text === '+') {
            return '0';
        }

        $sign = $text[0] === '-' ? '-' : '';
        $text = ltrim($text, '+-');

        if (str_contains($text, '.')) {
            [$whole, $fraction] = explode('.', $text, 2);
            $fraction = rtrim($fraction, '0');
            $text = $fraction === '' ? $whole : $whole . '.' . $fraction;
        }

        $whole = ltrim(str_contains($text, '.') ? strstr($text, '.', true) : $text, '0');
        $rest = str_contains($text, '.') ? strstr($text, '.') : '';
        $text = ($whole === '' ? '0' : $whole) . $rest;

        return $text === '0' ? '0' : $sign . $text;
    }
}
