<?php

namespace App\Services\Odoo\Matching;

use App\Enums\Odoo\Matching\CaseState;
use App\Enums\Odoo\MatchState;
use App\Models\Admin;
use App\Models\Odoo\Matching\MatchingCase;
use App\Models\Odoo\Matching\MatchingItem;
use App\Services\Approvals\ApprovalAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The list of differences. A case follows its records: it opens when they disagree, moves when the disagreement does, settles by itself when they agree, and opens again
 * when they stop. Nobody can close one by hand; two people can agree that it may stay, for the figures they saw.
 */
class CaseBook
{
    public const REASONS = ['timing', 'wrong_amount', 'wrong_record', 'not_recorded', 'recorded_twice', 'fee_or_tax', 'exchange', 'fault_of_a_connection', 'other'];
    private const LIGHT = 1;
    private const MIDDLE = 2;
    private const HEAVY = 3;

    public function __construct(private readonly Trail $trail, private readonly ApprovalAccess $access)
    {
    }

    /** @param array<string, mixed>|null $before how the item stood, where it stood at all */
    public function follow(MatchingItem $item, ?array $before, bool $hasMoved): void
    {
        $case = MatchingCase::query()->where('odoo_matching_item_id', $item->id)->first();
        $isDifference = $this->isDifference($item);
        if ($case === null) {
            $isDifference && $this->open($item);

            return;
        }
        if (!$hasMoved) {
            return;
        }
        if ($this->agrees($item)) {
            $case->state !== CaseState::Settled && $this->move($case, $item, CaseState::Settled, 'settled', $before);

            return;
        }
        if (!$isDifference) {
            // It cannot be seen well enough to say whether it still is one, so whatever was decided about it stands.
            $this->trail->add(scopeId: (int) $item->odoo_scope_id, about: Trail::CASE, aboutId: (int) $case->id, what: 'cannot_be_seen', before: $before, after: ItemBook::short($item));

            return;
        }
        $isAsAgreed = $case->explained_mark === $item->mark;
        $wasAnswered = in_array($case->state, [CaseState::Settled, CaseState::Explained], true);
        $this->move($case, $item, $isAsAgreed ? CaseState::Explained : $this->stateOf($item), $wasAnswered && !$isAsAgreed ? 'opened_again' : 'moved', $before);
    }

    public static function weightOf(MatchingItem $item): int
    {
        return match (true) {
            in_array($item->state, [MatchState::Duplicate, MatchState::MissingHere, MatchState::MissingInOdoo], true) => self::HEAVY,
            $item->state === MatchState::Differs => str_starts_with($item->reason, 'another_') || $item->reason === 'one_record_says_two_things' ? self::HEAVY : self::MIDDLE,
            $item->state === MatchState::Partial, $item->reason === 'overdue' => self::MIDDLE,
            default => self::LIGHT,
        };
    }

    /**
     * Who looks after it, why it is so and by when. None of it closes the case.
     *
     * @param array{assigned_to: ?int, reason: ?string, due_on: ?string, note: ?string} $said
     * @throws MatchingRefused
     */
    public function describe(MatchingCase $case, array $said, int $by): void
    {
        $person = $said['assigned_to'] === null ? null : Admin::query()->find($said['assigned_to']);
        if ($said['assigned_to'] !== null && ($person === null || !$this->access->holdsAny(admin: $person, modules: [Proposals::MODULE]))) {
            throw new MatchingRefused(translate('this_person_cannot_open_the_matching_pages'));
        }
        DB::transaction(function () use ($case, $said, $by): void {
            $case = MatchingCase::query()->whereKey($case->id)->lockForUpdate()->first();
            $before = $this->described($case);
            $case->fill(['assigned_to' => $said['assigned_to'], 'reason' => $said['reason'], 'due_on' => $said['due_on'], 'note' => $said['note']])->save();
            $after = $this->described($case);
            $before === $after || $this->trail->add(scopeId: (int) $case->odoo_scope_id, about: Trail::CASE, aboutId: (int) $case->id, what: 'described', by: $by, note: $said['note'], before: $before, after: $after);
        });
    }

    /** Whoever may look after a difference. @return Collection<int, Admin> */
    public function people(): Collection
    {
        return Admin::query()->where('status', 1)->orderBy('name')->get()->filter(fn (Admin $person): bool => $this->access->holdsAny(admin: $person, modules: [Proposals::MODULE]))->values();
    }

    /** Two people agreed that it may stay as it is. */
    public function explain(MatchingCase $case, MatchingItem $item, int $by, string $why): void
    {
        $case->fill(['state' => CaseState::Explained, 'explained_mark' => $item->mark, 'closed_at' => now()])->save();
        $this->trail->add(scopeId: (int) $case->odoo_scope_id, about: Trail::CASE, aboutId: (int) $case->id, what: 'explained', by: $by, note: $why, after: ItemBook::short($item));
    }

    public function handOver(MatchingCase $case, int $by, string $why, ?string $reference): void
    {
        $case->fill(['state' => CaseState::HandedOver])->save();
        $this->trail->add(scopeId: (int) $case->odoo_scope_id, about: Trail::CASE, aboutId: (int) $case->id, what: 'handed_over', by: $by, note: $why, after: ['reference' => $reference]);
    }

    private function open(MatchingItem $item): void
    {
        $case = MatchingCase::query()->create([
            'odoo_scope_id' => $item->odoo_scope_id, 'odoo_matching_item_id' => $item->id, 'state' => $this->stateOf($item), 'weight' => self::weightOf($item), 'opened_on' => $item->happened_on, 'due_on' => $item->due_on,
        ]);
        $this->trail->add(scopeId: (int) $item->odoo_scope_id, about: Trail::CASE, aboutId: (int) $case->id, what: 'opened', after: ItemBook::short($item));
    }

    /** @param array<string, mixed>|null $before */
    private function move(MatchingCase $case, MatchingItem $item, CaseState $state, string $what, ?array $before): void
    {
        $isAnswered = in_array($state, [CaseState::Settled, CaseState::Explained], true);
        $case->fill(['state' => $state, 'weight' => self::weightOf($item), 'closed_at' => $isAnswered ? now() : null, 'due_on' => $case->due_on ?? $item->due_on])->save();
        $this->trail->add(scopeId: (int) $item->odoo_scope_id, about: Trail::CASE, aboutId: (int) $case->id, what: $what, before: $before, after: ItemBook::short($item));
    }

    private function stateOf(MatchingItem $item): CaseState
    {
        return $item->state === MatchState::AwaitingTransfer && $item->reason !== 'overdue' ? CaseState::Waiting : CaseState::Open;
    }

    private function agrees(MatchingItem $item): bool
    {
        return in_array($item->state, [MatchState::Matched, MatchState::MatchedWithinRounding, MatchState::NotApplicable], true);
    }

    private function isDifference(MatchingItem $item): bool
    {
        return !$item->is_pending && !$this->agrees($item) && $item->state !== MatchState::NoEvidence;
    }

    /** @return array<string, mixed> */
    private function described(MatchingCase $case): array
    {
        return ['assigned_to' => $case->assigned_to, 'reason' => $case->reason, 'due_on' => $case->due_on?->toDateString(), 'note' => $case->note];
    }
}
