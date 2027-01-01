<?php

namespace App\Services\Payments\Engine\Routing;

use App\Enums\Payments\WhyThisAccount;
use App\Models\PaymentAccountAssignment;
use Brick\Math\BigDecimal;

/**
 * Which of two assignments that both fit is the closer one (docs/payments/PROGRAM.md, rule 4): a country of
 * the order that is named before any, then fewer channels, then fewer ways, then a narrower band of
 * amounts, then the smaller priority. Two that come out alike have no winner, and never the first row of the table.
 */
final class AssignmentRank
{
    /** Below zero where the first is the closer one, zero where they are alike. */
    public static function compare(PaymentAccountAssignment $one, PaymentAccountAssignment $other): int
    {
        foreach (self::steps(one: $one, other: $other) as $step) {
            if ($step !== 0) {
                return $step;
            }
        }

        return 0;
    }

    public static function why(PaymentAccountAssignment $winner, ?PaymentAccountAssignment $next): WhyThisAccount
    {
        if ($next === null) {
            return WhyThisAccount::ONLY_ONE;
        }
        foreach (self::steps(one: $winner, other: $next) as $why => $step) {
            if ($step !== 0) {
                return WhyThisAccount::from($why);
            }
        }

        return WhyThisAccount::ONLY_ONE;
    }

    /**
     * Would there be a payment that both take and neither is closer to? Accounts of two environments never meet, and two that are both divided into ways
     * meet only in a way they both carry, and at the same place.
     */
    public static function areAlike(PaymentAccountAssignment $one, PaymentAccountAssignment $other, ?WaysOfAnAssignment $ways = null, ?WaysOfAnAssignment $otherWays = null): bool
    {
        return $one->gateway === $other->gateway
            && $one->market === $other->market
            && (int) $one->company_id === (int) $other->company_id
            && $one->currency === $other->currency
            && array_intersect($one->channelsOpen(), $other->channelsOpen()) !== []
            && self::countriesMeet(one: $one, other: $other)
            && self::amountsMeet(one: $one, other: $other)
            && self::datesMeet(one: $one, other: $other)
            && self::waysMeet(ways: $ways, others: $otherWays)
            && self::compare(one: $one, other: $other) === 0;
    }

    /** @return iterable<string, int> */
    private static function steps(PaymentAccountAssignment $one, PaymentAccountAssignment $other): iterable
    {
        yield WhyThisAccount::NARROWER_COUNTRY->value => self::countries($one) <=> self::countries($other);
        yield WhyThisAccount::NARROWER_CHANNEL->value => count($one->channels ?? []) <=> count($other->channels ?? []);
        yield WhyThisAccount::NARROWER_METHOD->value => count($one->methods ?? []) <=> count($other->methods ?? []);
        yield WhyThisAccount::NARROWER_AMOUNT->value => self::compareBands(one: $one, other: $other);
        yield WhyThisAccount::SMALLER_PRIORITY->value => (int) $one->priority <=> (int) $other->priority;
    }

    /** A band with an end is narrower than one without; of two without an end the one that starts higher is. */
    private static function compareBands(PaymentAccountAssignment $one, PaymentAccountAssignment $other): int
    {
        [$from, $to] = self::band(assignment: $one);
        [$otherFrom, $otherTo] = self::band(assignment: $other);
        if ($to === null || $otherTo === null) {
            return ($to === null) <=> ($otherTo === null) ?: $otherFrom->compareTo($from);
        }

        return $to->minus($from)->compareTo($otherTo->minus($otherFrom));
    }

    private static function amountsMeet(PaymentAccountAssignment $one, PaymentAccountAssignment $other): bool
    {
        [$from, $to] = self::band(assignment: $one);
        [$otherFrom, $otherTo] = self::band(assignment: $other);

        return ($to === null || $to->isGreaterThanOrEqualTo($otherFrom)) && ($otherTo === null || $otherTo->isGreaterThanOrEqualTo($from));
    }

    private static function datesMeet(PaymentAccountAssignment $one, PaymentAccountAssignment $other): bool
    {
        [$from, $to] = $one->daysOpen();
        [$otherFrom, $otherTo] = $other->daysOpen();

        return ($to === null || $otherFrom === null || $to > $otherFrom) && ($otherTo === null || $from === null || $otherTo > $from);
    }

    private static function waysMeet(?WaysOfAnAssignment $ways, ?WaysOfAnAssignment $others): bool
    {
        if ($ways?->isDivided() !== true || $others?->isDivided() !== true) {
            return true;
        }
        foreach ($ways->entries() as $way) {
            if ($others->whyNot(way: $way) === null && $others->priorityOf(way: $way) === $ways->priorityOf(way: $way)) {
                return true;
            }
        }
        foreach ($others->entries() as $way) {
            if ($ways->whyNot(way: $way) === null && $others->priorityOf(way: $way) === $ways->priorityOf(way: $way)) {
                return true;
            }
        }

        return false;
    }

    private static function countriesMeet(PaymentAccountAssignment $one, PaymentAccountAssignment $other): bool
    {
        [$countries, $others] = [$one->orderCountriesOpen(), $other->orderCountriesOpen()];

        return $countries === null || $others === null || array_intersect($countries, $others) !== [];
    }

    /** How many countries it names, and one that names none is wider than any that does. */
    private static function countries(PaymentAccountAssignment $assignment): int
    {
        return count($assignment->order_countries ?? []) ?: PHP_INT_MAX;
    }

    /** @return array{BigDecimal, ?BigDecimal} */
    private static function band(PaymentAccountAssignment $assignment): array
    {
        return [BigDecimal::of($assignment->min_amount ?? 0), $assignment->max_amount === null ? null : BigDecimal::of($assignment->max_amount)];
    }
}
