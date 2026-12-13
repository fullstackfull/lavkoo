<?php

namespace App\Services\Catalogue;

/**
 * The price a customer asked to browse between, when what they typed is a number.
 *
 * Five copies of the same two `when()` clauses filter the catalogue by `min_price` and `max_price`, and all five read the raw posted
 * value. Nothing on any of their paths is a rule set, so the posted-figure census reports eight lines for them. Read, the clauses say:
 *
 *     ->when(($request['min_price'] != null && $request['min_price'] > 0), ...)   // the figure through Convert::usdPaymentModule
 *     ->when(($request['max_price'] != null), ...)                                // the same
 *
 * `'banana' != null` is true, and the converter takes `float|int|string|null` and answers `floatval('banana')`, which is 0.0. So
 * `?max_price=banana` applied `unit_price <= 0` and showed an empty catalogue on a shop full of products -- not a crash, a wrong answer,
 * which is why no exception ever pointed at it. A word in `min_price` was worse than useless in the other direction: `'banana' > '5'` is
 * TRUE as a string comparison, so the three browsing screens told the customer their minimum exceeded their maximum.
 *
 * This answers null for anything that is not a number, which every call site already treats as "no filter asked for". Numbers are left
 * exactly as they were: a `min_price` of 0 is still ignored by the caller's own `> 0`, a `max_price` of 0 is still applied, and a negative
 * figure still filters, because changing what a NUMBER means would change a storefront that has behaved that way since the first commit.
 * Only the non-numeric case moves, from zero to absent.
 */
final class PriceFilter
{
    /** The figure as a number, or null when the caller sent something that is not one. */
    public static function askedFor(mixed $value): float|int|null
    {
        if (!is_numeric($value)) {
            return null;
        }

        return $value + 0;
    }

    /** Whether the two ends of the range are both numbers and the wrong way round, which is the one thing the screens refuse. */
    public static function isTheWrongWayRound(mixed $from, mixed $to): bool
    {
        $min = self::askedFor($from);
        $max = self::askedFor($to);

        return $min !== null && $max !== null && $min > $max;
    }
}
