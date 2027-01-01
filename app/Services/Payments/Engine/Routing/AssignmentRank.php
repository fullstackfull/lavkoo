<?php

namespace App\Services\Payments\Engine\Routing;

use App\Enums\Payments\WhyThisAccount;
use App\Models\PaymentAccountAssignment;
use Brick\Math\BigDecimal;

/**
 * Which of two assignments that both fit is the closer one (docs/payments/PROGRAM.md, rule 4): fewer channels, then fewer ways, then a narrower band of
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

    /** Would there be a payment that both take and neither is closer to? Accounts of two environments never meet. */
    public static function areAlike(PaymentAccountAssignment $one, PaymentAccountAssignment $other): bool
    {
        return $one->gateway === $other->gateway
            && $one->market === $other->market
            && (int) $one->company_id === (int) $other->company_id
            && $one->currency === $other->currency
            && array_intersect($one->channels ?? [], $other->channels ?? []) !== []
            && self::amountsMeet(one: $one, other: $other)
            && self::datesMeet(one: $one, other: $other)
            && self::compare(one: $one, other: $other) === 0;
    }

    /** @return iterable<string, int> */
    private static function steps(PaymentAccountAssignment $one, PaymentAccountAssignment $other): iterable
    {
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
        return ($one->ends_at === null || $other->starts_at === null || $one->ends_at > $other->starts_at)
            && ($other->ends_at === null || $one->starts_at === null || $other->ends_at > $one->starts_at);
    }

    /** @return array{BigDecimal, ?BigDecimal} */
    private static function band(PaymentAccountAssignment $assignment): array
    {
        return [BigDecimal::of($assignment->min_amount ?? 0), $assignment->max_amount === null ? null : BigDecimal::of($assignment->max_amount)];
    }
}
