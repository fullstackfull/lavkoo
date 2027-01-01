<?php

namespace App\Services\Odoo\Taxes;

use App\Enums\Odoo\TaxDirection;
use App\Enums\Odoo\TaxGap;
use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxRuleState;
use App\Models\OdooTaxRegistration;
use App\Models\OdooTaxRule;
use App\Services\Odoo\Taxes\Data\RuleChoice;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use Illuminate\Support\Collection;

/** The rules and registrations of a company in a country, and which of them speaks for a line on its day. */
class TaxRuleBook
{
    /** @return Collection<int, OdooTaxRule> the company's own rules and the proposals of the register for that country */
    public function rulesOf(int $legalEntityId, string $country): Collection
    {
        return OdooTaxRule::query()->whereIn('legal_entity_id', [OdooTaxRule::REGISTER, $legalEntityId])->where('country', $country)->orderBy('id')->get();
    }

    /** The registration that stands on a day, and only when a person confirmed it. */
    public function registrationOn(int $legalEntityId, string $country, TaxKind $kind, string $day): ?OdooTaxRegistration
    {
        return OdooTaxRegistration::query()
            ->where('legal_entity_id', $legalEntityId)
            ->where('country', $country)
            ->where('tax_kind', $kind->value)
            ->whereNotNull('confirmed_at')
            ->whereDate('begins_on', '<=', $day)
            ->where(static fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day))
            ->orderByDesc('begins_on')
            ->first();
    }

    /**
     * The narrowest rule wins. A narrower one that could apply, if only a fact were known, keeps the line undecided: choosing the wider one would be
     * a guess about that fact. Two equally narrow ones are a conflict for a person.
     *
     * @param Collection<int, OdooTaxRule> $rules
     */
    public function choose(Collection $rules, TaxKind $kind, TaxQuestion $question): RuleChoice
    {
        $isFromNobodyKnowsWhere = $this->isAServiceBought($question) && ($question->facts['from'] ?? null) === null;
        if ($kind === TaxKind::Withholding && $isFromNobodyKnowsWhere) {
            return RuleChoice::none(gap: TaxGap::PartyCountryMissing);
        }
        $ofTheKind = $rules->filter(static fn (OdooTaxRule $rule): bool => $rule->tax_kind === $kind && $rule->direction === $question->direction);
        $best = [];
        $narrowest = -1;
        $unsure = [];

        foreach ($ofTheKind->filter(static fn (OdooTaxRule $rule): bool => $rule->decides() && $rule->covers($question->taxDate)) as $rule) {
            [$matches, $unknown] = $this->meets($rule, $question);
            $width = count($rule->conditions ?? []);
            if (!$matches) {
                continue;
            }
            if ($unknown !== null) {
                $unsure[$width] ??= $unknown;
                continue;
            }
            if ($width > $narrowest) {
                [$best, $narrowest] = [[], $width];
            }
            if ($width === $narrowest) {
                $best[] = $rule;
            }
        }

        foreach ($unsure as $width => $fact) {
            if ($width >= $narrowest) {
                return $fact === 'from' && $isFromNobodyKnowsWhere
                    ? RuleChoice::none(gap: TaxGap::PartyCountryMissing)
                    : RuleChoice::none(gap: TaxGap::FactMissing, gapOf: $fact);
            }
        }
        if (count($best) > 1) {
            return RuleChoice::none(gap: TaxGap::RulesConflict, gapOf: $best[0]->code);
        }
        if ($best !== []) {
            return RuleChoice::of($best[0]);
        }

        return RuleChoice::none(gap: $this->isOnlyProposed($ofTheKind, $question) ? TaxGap::RuleOnlyProposed : TaxGap::NoRule);
    }

    /** Whether the company has any rule of a tax that not every line meets, such as excise, that this line could meet. @param Collection<int, OdooTaxRule> $rules */
    public function couldMeet(Collection $rules, TaxKind $kind, TaxQuestion $question): bool
    {
        return $rules->contains(fn (OdooTaxRule $rule): bool => $rule->legal_entity_id !== OdooTaxRule::REGISTER
            && $rule->tax_kind === $kind
            && $rule->direction === $question->direction
            && $rule->covers($question->taxDate)
            && $this->meets($rule, $question)[0]);
    }

    /** @param Collection<int, OdooTaxRule> $rules */
    private function isOnlyProposed(Collection $rules, TaxQuestion $question): bool
    {
        return $rules->contains(fn (OdooTaxRule $rule): bool => !$rule->decides()
            && $rule->state !== TaxRuleState::DoesNotApply
            && ($rule->begins_on === null || $rule->covers($question->taxDate))
            && $this->meets($rule, $question)[0]);
    }

    /** @return array{0: bool, 1: string|null} whether nothing known speaks against it, and the first fact it asks for that nobody knows */
    private function meets(OdooTaxRule $rule, TaxQuestion $question): array
    {
        $facts = $question->everyFact();
        $unknown = null;

        foreach ($rule->conditions ?? [] as $fact => $allowed) {
            $value = $facts[$fact] ?? null;
            if ($value === null) {
                $unknown ??= (string) $fact;
                continue;
            }
            if (!$this->isAmong(value: $value, allowed: (array) $allowed, home: (string) $question->country, isPlace: in_array($fact, ['from', 'to'], true))) {
                return [false, null];
            }
        }

        return [true, $unknown];
    }

    /** @param list<string> $allowed */
    private function isAmong(string $value, array $allowed, string $home, bool $isPlace): bool
    {
        return in_array($value, $allowed, true)
            || ($isPlace && in_array($value === $home ? 'home' : 'abroad', $allowed, true));
    }

    /** @return list<TaxKind> the taxes a line of this direction must have an answer for */
    public function kindsAskedOf(Collection $rules, TaxQuestion $question): array
    {
        $kinds = $question->direction === TaxDirection::Import ? [TaxKind::Customs, TaxKind::Consumption] : [TaxKind::Consumption];
        if ($this->isAServiceBought($question) && ($question->facts['from'] ?? null) !== $question->country) {
            $kinds[] = TaxKind::Withholding;
        }
        if ($this->couldMeet(rules: $rules, kind: TaxKind::Excise, question: $question)) {
            $kinds[] = TaxKind::Excise;
        }

        return $kinds;
    }

    /** What is paid for it may bear a tax that is kept back, by where the supplier is. */
    private function isAServiceBought(TaxQuestion $question): bool
    {
        return $question->direction === TaxDirection::Purchase && in_array($question->subject, [TaxQuestion::FEE, TaxQuestion::SERVICE], true);
    }
}
