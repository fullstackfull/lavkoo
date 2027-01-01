<?php

namespace App\Services\Fulfillment\Decision\Rules;

use App\Enums\Fulfillment\HowTheOwnerRanks;
use App\Enums\Fulfillment\ParcelJob;
use App\Enums\Fulfillment\RuleKind;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\Reason;

/**
 * One rule of the owner: of which parcels it speaks, and who ships them or may not.
 *
 * All conditions hold together, and each may have several choices and exceptions. A rule without conditions speaks of every parcel of its job.
 */
final readonly class OwnersRule
{
    /**
     * @param int $id 0 for one that was never saved
     * @param int $priority the smaller the sooner; a ban has none
     * @param list<ParcelJob> $jobs
     * @param list<Condition> $conditions
     * @param list<CompanyOfARule> $companies whom it gives the parcel to, in the places the owner gave
     * @param list<string> $banned keys of accounts, or codes of companies for all their accounts; empty bans everybody
     * @param list<int> $exceptedBy roles of the team who may pass the ban for one parcel by hand
     */
    public function __construct(
        public int $id,
        public string $title,
        public RuleKind $kind,
        public bool $isOn = true,
        public int $priority = 100,
        public array $jobs = [ParcelJob::Deliver],
        public array $conditions = [],
        public array $companies = [],
        public HowTheOwnerRanks $ranks = HowTheOwnerRanks::OwnPlaces,
        public array $banned = [],
        public array $exceptedBy = [],
    ) {
    }

    /**
     * @param array<string, mixed> $said
     * @throws NotAllowed
     */
    public static function fromArray(array $said): self
    {
        $title = trim((string) ($said['title'] ?? ''));
        $kind = RuleKind::tryFrom((string) ($said['kind'] ?? ''));
        $jobs = array_values(array_filter(array_map(static fn (mixed $job): ?ParcelJob => ParcelJob::tryFrom((string) $job), (array) ($said['jobs'] ?? [ParcelJob::Deliver->value]))));
        $companies = array_map(CompanyOfARule::fromArray(...), array_values((array) ($said['companies'] ?? [])));
        $banned = array_values(array_map(strval(...), (array) ($said['banned'] ?? [])));
        $wrong = match (true) {
            $title === '' || mb_strlen($title) > 120 => 'a_rule_needs_a_name',
            $kind === null || $jobs === [] => 'a_rule_has_to_say_what_it_is_for',
            $kind === RuleKind::Assign && $companies === [] => 'a_rule_has_to_name_a_company',
            count($companies) !== count(array_unique(array_map(static fn (CompanyOfARule $one): string => $one->mark(), $companies))) => 'a_rule_names_the_same_company_twice',
            array_filter($banned, static fn (string $one): bool => preg_match('/^[a-z0-9_]{1,40}(:\d{1,18})?$/', $one) !== 1) !== [] => 'a_rule_names_an_account_that_is_not_there',
            default => null,
        };
        if ($wrong !== null) {
            throw new NotAllowed([new Reason(key: $wrong, with: ['rule' => $title], repairKey: 'correct_the_rule')]);
        }
        $conditions = (array) ($said['conditions'] ?? []);

        return new self(
            id: (int) ($said['id'] ?? 0), title: $title, kind: $kind, isOn: (bool) ($said['on'] ?? true), priority: max(0, (int) ($said['priority'] ?? 100)), jobs: $jobs,
            conditions: array_map(static fn (string $fact, mixed $of): Condition => Condition::of($fact, (array) $of), array_map(strval(...), array_keys($conditions)), array_values($conditions)),
            companies: $kind === RuleKind::Assign ? $companies : [],
            ranks: HowTheOwnerRanks::tryFrom((string) ($said['ranks'] ?? '')) ?? HowTheOwnerRanks::OwnPlaces,
            banned: $kind === RuleKind::Ban ? $banned : [],
            exceptedBy: $kind === RuleKind::Ban ? array_values(array_map(intval(...), (array) ($said['excepted_by'] ?? []))) : [],
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $conditions = [];
        foreach ($this->conditions as $condition) {
            $conditions[$condition->fact->value] = $condition->toArray();
        }

        return [
            'id' => $this->id, 'title' => $this->title, 'kind' => $this->kind->value, 'on' => $this->isOn, 'priority' => $this->priority,
            'jobs' => array_map(static fn (ParcelJob $job): string => $job->value, $this->jobs), 'conditions' => $conditions,
            'companies' => array_map(static fn (CompanyOfARule $one): array => $one->toArray(), $this->companies), 'ranks' => $this->ranks->value,
            'banned' => $this->banned, 'excepted_by' => $this->exceptedBy,
        ];
    }

    public function numbered(int $id): self
    {
        return self::fromArray(['id' => $id] + $this->toArray());
    }
}
