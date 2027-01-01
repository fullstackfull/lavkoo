<?php

namespace App\Services\Fulfillment\Centre;

use App\Enums\Fulfillment\RuleFact;
use App\Enums\Fulfillment\RuleKind;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use App\Services\Fulfillment\Decision\Rules\OwnersRule;
use App\Services\Fulfillment\Decision\Rules\OwnersRules;
use App\Services\Fulfillment\Decision\Rules\RuleInWords;
use App\Services\Fulfillment\Decision\Trying\EffectOnASample;
use App\Services\Fulfillment\Decision\Trying\TryingTheRules;
use Illuminate\Support\Collection;

/** What the pages of the rules show: each rule in words, what waits, who wrote which version, and what a change would do to made-up parcels. */
final readonly class PageOfTheRules
{
    public function __construct(
        private OwnersRules $rules,
        private DraftOfTheRules $draft,
        private RuleInWords $words,
        private TryingTheRules $trying,
        private CompaniesOfTheShop $companies,
        private ChoicesOfAFact $choices,
    ) {
    }

    /** @param int|null $number an older version to look at; the draft, or what is in force, where nobody asks for one @return array<string, mixed>|null null where there is no such version */
    public function all(?int $number): ?array
    {
        $current = $this->rules->current();
        $shown = $number === null ? null : $this->rules->version($number);
        if ($number !== null && $shown === null) {
            return null;
        }
        $draft = $this->draft->waiting();
        $history = $this->rules->history();
        $rules = $shown === null ? array_map(OwnersRule::fromArray(...), $this->draft->rules()) : $shown->rules;

        return [
            'isOn' => OwnersRules::areOn(), 'current' => $current, 'shown' => $shown, 'draft' => $shown === null ? $draft : null, 'history' => $history,
            'changes' => $draft === null || $shown !== null ? null : $this->draft->changes(),
            'people' => Admin::query()->whereIn('id', [...$history->pluck('saved_by'), $draft?->written_by])->pluck('name', 'id'),
            'bans' => $this->inWords($rules, RuleKind::Ban), 'assigns' => $this->inWords($rules, RuleKind::Assign),
        ];
    }

    /** @param array<string, mixed>|null $rule @return array<string, mixed> what the page of one rule is filled with */
    public function one(?array $rule): array
    {
        $names = [];
        foreach ((array) ($rule['conditions'] ?? []) as $fact => $said) {
            $known = RuleFact::tryFrom((string) $fact);
            $names[$fact] = $known === null ? [] : $this->choices->named($known, array_values(array_unique([...($said['in'] ?? []), ...($said['not_in'] ?? [])])));
        }

        return ['rule' => $rule, 'names' => $names, 'facts' => collect(RuleFact::cases())->groupBy(static fn (RuleFact $fact): string => $fact->group()), 'accounts' => $this->accounts(), 'roles' => AdminRole::query()->where('id', '>', 1)->orderBy('name')->pluck('name', 'id')];
    }

    /** @param array<string, mixed> $said @return array{words: list<string>, effect: list<array>} @throws NotAllowed where the rule is not whole */
    public function beforeItIsSaved(array $said): array
    {
        return ['words' => $this->words->of(OwnersRule::fromArray($said)), 'effect' => $this->effect($this->draft->with($said))];
    }

    /** @param list<array<string, mixed>> $rules @return list<array{sample: string, before: string, after: string, isAnother: bool}> what is different stands first */
    public function effect(array $rules): array
    {
        return collect($this->trying->effectOf($rules))
            ->map(fn (EffectOnASample $one): array => ['sample' => $this->inShort($one->sample), 'before' => self::answer($one->before), 'after' => self::answer($one->after), 'isAnother' => $one->isAnother()])
            ->sortByDesc('isAnother')->values()->all();
    }

    /** @return array<string, string> the accounts with their services, by what a chooser sends */
    public function accounts(): array
    {
        $accounts = [];
        foreach ($this->companies->all() as $company) {
            foreach ($company['accounts'] as $account) {
                $accounts += self::withItsServices($account['standing']);
            }
        }

        return $accounts;
    }

    /** @return array<string, string> */
    private static function withItsServices(StandingOfAnAccount $standing): array
    {
        $key = $standing->account->key();
        $services = ["{$key}|" => $standing->name()];
        foreach ($standing->describes?->services ?? [] as $service) {
            $services["{$key}|{$service->code}"] = $standing->name() . ': ' . translateIfKnown($service->labelKey);
        }

        return $services;
    }

    /** @param list<OwnersRule> $rules @return Collection<int, array{rule: OwnersRule, words: list<string>}> in the order they are asked */
    private function inWords(array $rules, RuleKind $kind): Collection
    {
        return collect($rules)->filter(static fn (OwnersRule $rule): bool => $rule->kind === $kind)
            ->sortBy([static fn (OwnersRule $one, OwnersRule $other): int => [!$one->isOn, $one->priority, $one->id] <=> [!$other->isOn, $other->priority, $other->id]])
            ->map(fn (OwnersRule $rule): array => ['rule' => $rule, 'words' => $this->words->of($rule)])->values();
    }

    private static function answer(WhoShips $answer): string
    {
        return $answer->isChosen() ? $answer->chosen->name : translate($answer->outcome->labelKey());
    }

    private function inShort(ParcelAsked $parcel): string
    {
        $line = $parcel->lines[0] ?? null;
        $names = array_filter(array_map(
            fn (array $one): ?string => in_array($one[1], [null, 0, '', '-'], true) ? null : translate($one[0]->labelKey()) . ': ' . $this->choices->named($one[0], [(string) $one[1]])[(string) $one[1]],
            [[RuleFact::Seller, $parcel->seller->sellerId], [RuleFact::City, $parcel->to->cityId], [RuleFact::Governorate, $parcel->to->governorateId], [RuleFact::Brand, $line?->brandId], [RuleFact::Product, $line?->productId]],
        ));
        $grams = $parcel->weightGrams();

        return sideBySide(array_values(array_filter([
            translate($parcel->job->labelKey()),
            strtr(translate('from_a_country_to_a_country'), [':from' => NameOfACountry::of($parcel->from) ?? translate('not_written_down'), ':to' => NameOfACountry::of($parcel->to->country) ?? translate('not_written_down')]),
            translate($parcel->payment->how->labelKey()),
            $grams === null ? null : strtr(translate('so_many_grams'), [':number' => (string) $grams]),
            ...$names,
        ])));
    }
}
