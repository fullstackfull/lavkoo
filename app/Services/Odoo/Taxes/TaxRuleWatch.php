<?php

namespace App\Services\Odoo\Taxes;

use App\Models\OdooTaxRule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What in the tax files needs a person soon: a rule about to begin or end, one that ended with nothing after it, one not checked for long. */
class TaxRuleWatch
{
    private const DAYS_AHEAD = 45;
    private const DAYS_A_CHECK_LASTS = 180;

    /** @return Collection<int, array{rule: OdooTaxRule, about: string}> */
    public function of(int $legalEntityId): Collection
    {
        $today = Carbon::today();
        $soon = $today->copy()->addDays(self::DAYS_AHEAD);
        $rules = OdooTaxRule::query()->where('legal_entity_id', $legalEntityId)->where('is_on', true)->get();

        return $rules->flatMap(static function (OdooTaxRule $rule) use ($rules, $today, $soon): array {
            $isFollowed = $rule->ends_on !== null && $rules->contains(static fn (OdooTaxRule $other): bool => $other->id !== $rule->id
                && $other->country === $rule->country
                && $other->tax_kind === $rule->tax_kind
                && $other->direction === $rule->direction
                && $other->conditions == $rule->conditions
                && $other->covers($rule->ends_on->copy()->addDay()->format('Y-m-d')));

            return array_values(array_filter([
                $rule->begins_on?->gt($today) && $rule->begins_on->lte($soon) ? ['rule' => $rule, 'about' => 'tax_watch_begins_soon'] : null,
                $rule->ends_on !== null && $rule->ends_on->lte($soon) && !$isFollowed ? ['rule' => $rule, 'about' => 'tax_watch_ends_with_nothing_after'] : null,
                $rule->last_checked_on === null || $rule->last_checked_on->lt($today->copy()->subDays(self::DAYS_A_CHECK_LASTS)) ? ['rule' => $rule, 'about' => 'tax_watch_check_is_old'] : null,
            ]));
        })->values();
    }
}
