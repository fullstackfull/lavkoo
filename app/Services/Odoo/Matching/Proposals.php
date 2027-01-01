<?php

namespace App\Services\Odoo\Matching;

use App\Enums\Odoo\Matching\CaseState;
use App\Enums\Odoo\Matching\ProposalKind;
use App\Enums\Odoo\Matching\ProposalState;
use App\Enums\Odoo\MatchState;
use App\Models\Admin;
use App\Models\ApprovalDecision;
use App\Models\ApprovalRequest;
use App\Models\Odoo\Matching\MatchingCase;
use App\Models\Odoo\Matching\MatchingClosing;
use App\Models\Odoo\Matching\MatchingItem;
use App\Models\Odoo\Matching\MatchingProposal;
use App\Models\Odoo\Matching\MatchingShare;
use App\Services\ApprovalEngine;
use App\Services\Approvals\ApprovalAccess;
use App\Services\Approvals\SecondApprover;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Matching\Contracts\TakesCorrections;
use App\Services\Odoo\Matching\Data\Correction;
use App\Services\Odoo\Matching\Data\Verdict;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Everything here that one person asks for and another has to agree to. It is agreed to for the figures that were seen: where they changed in the meantime
 * nothing is done, and it is said so. No agreement ever changes an amount: a correction goes to the part that owns the document.
 */
class Proposals
{
    /** The door of the panel these requests belong to. */
    public const MODULE = 'operational_costs';
    private const PREFIX = 'odoo_matching_';

    public function __construct(
        private readonly Application $app,
        private readonly ApprovalEngine $engine,
        private readonly ApprovalAccess $access,
        private readonly MatchingScopes $scopes,
        private readonly RecordShares $shares,
        private readonly RoundingLimits $limits,
        private readonly CaseBook $cases,
        private readonly Trail $trail,
        private readonly MatchingRuns $runs,
        private readonly ClosedMonths $closed,
    ) {
    }

    /**
     * This record belongs to that event, with this much of it. An amount alone is no reason: whoever asks names what shows it.
     *
     * @throws MatchingRefused
     */
    public function tie(OdooScope $scope, MatchingItem $from, int $record, string $toEvent, string $amount, string $why, int $by): MatchingProposal
    {
        $kept = $from->evidence[$record] ?? throw new MatchingRefused(translate('this_record_is_not_there_any_more'));
        $row = RecordShares::rowOf($kept, $from->event);
        $to = MatchingItem::query()->where(['odoo_scope_id' => $scope->id, 'event_key' => Verdict::keyOf($from->kind, $toEvent)])->first();
        $part = Money::of($amount);
        $refusal = match (true) {
            $to === null || $to->id === $from->id => translate('there_is_no_such_event_to_tie_it_to'),
            isset($row->figures[RecordShares::TIED_BY]) => translate('this_record_was_tied_by_two_people_already'),
            !$row->isFinal => translate('a_record_that_is_not_final_cannot_be_tied'),
            !collect($to->evidence)->contains('currency', $row->currency) => translate('the_two_are_not_in_one_currency'),
            $part->isZero() || $part->isNegative() !== Money::of($row->amount)->isNegative() || $part->abs()->compareTo(Money::of($row->amount)->abs()) > 0 => translate('only_what_is_still_open_of_a_record_can_be_tied'),
            default => null,
        };
        $refusal === null || throw new MatchingRefused($refusal);

        return $this->ask($scope, ProposalKind::Tie, $from->case()->first(), $from->mark, [
            'from' => $from->event, 'to' => $toEvent, 'kind' => $from->kind, 'reference' => $row->reference, 'currency' => $row->currency, 'amount' => $part->toStorage(), 'record' => $kept,
        ], $why, $by, $this->words([$row->reference, $toEvent, amountWithCode(amount: $part->toStorage(), currencyCode: $row->currency)]));
    }

    /** @throws MatchingRefused */
    public function accept(OdooScope $scope, MatchingCase $case, string $why, int $by): MatchingProposal
    {
        $item = $case->item()->firstOrFail();
        $this->refuseIfAnswered($case);
        if ($item->state === MatchState::NoEvidence || CaseBook::weightOf($item) > 2) {
            throw new MatchingRefused(translate('this_can_be_corrected_but_not_left_as_it_is'));
        }

        return $this->ask($scope, ProposalKind::Accept, $case, $item->mark, ItemBook::short($item), $why, $by, $this->wordsOf($item));
    }

    /** @throws MatchingRefused */
    public function correct(OdooScope $scope, MatchingCase $case, string $why, int $by): MatchingProposal
    {
        $item = $case->item()->firstOrFail();
        $this->refuseIfAnswered($case);
        if ($item->state === MatchState::NoEvidence) {
            throw new MatchingRefused(translate('what_was_not_read_cannot_be_corrected'));
        }

        return $this->ask($scope, ProposalKind::Correction, $case, $item->mark, ItemBook::short($item), $why, $by, $this->wordsOf($item));
    }

    /** @throws MatchingRefused */
    public function limit(OdooScope $scope, string $kind, string $currency, string $amount, string $why, int $by): MatchingProposal
    {
        $asked = ['kind' => $kind, 'currency' => $currency, 'amount' => $this->limits->check($currency, $amount)];

        return $this->ask($scope, ProposalKind::Limit, null, null, $asked, $why, $by, $this->words([MatchingWords::of(group: 'kind', code: $kind), amountWithCode(amount: $amount, currencyCode: $currency)]));
    }

    /** @throws MatchingRefused */
    public function closing(OdooScope $scope, MatchingClosing $closing, string $why, int $by): MatchingProposal
    {
        return DB::transaction(function () use ($scope, $closing, $why, $by): MatchingProposal {
            $closing = MatchingClosing::query()->whereKey($closing->id)->lockForUpdate()->firstOrFail();
            $refusal = match (true) {
                $closing->state !== MatchingClosing::FROZEN => translate('this_result_was_answered_already'),
                $closing->blockers !== [] => translate('a_month_with_open_differences_cannot_be_approved'),
                !$this->closed->isUntouched($closing) || $this->closed->hasMovedSince($closing) => translate('the_frozen_result_is_not_what_was_frozen'),
                default => null,
            };
            $refusal === null || throw new MatchingRefused($refusal);
            $closing->fill(['state' => MatchingClosing::ASKED])->save();

            return $this->ask($scope, ProposalKind::Closing, null, $closing->digest, ['closing' => (int) $closing->id], $why, $by, $this->words([$this->scopes->nameOf($scope), $closing->period_from->format('Y-m')]));
        });
    }

    /** @throws MatchingRefused */
    public function answer(MatchingProposal $proposal, bool $agrees, Admin $admin, ?string $note = null): void
    {
        $request = ApprovalRequest::query()->find($proposal->approval_request_id) ?? throw new MatchingRefused(translate('approval_request_not_found'));
        $decide = $agrees ? $this->engine->approve(...) : $this->engine->reject(...);
        $refusal = $this->access->refusal(request: $request, admin: $admin)
            ?? (($decide($request, actorId: $admin->getKey(), actorType: ApprovalAccess::ASKED_BY_AN_ADMIN, actorName: $admin->name, note: $note))['reason'] ?? null);
        $refusal === null || throw new MatchingRefused(MatchingWords::known($refusal));
    }

    /** Called when a request of the approvals was saved: what was asked for happens in the same transaction as the answer, whichever page gave it. */
    public static function heard(ApprovalRequest $request): void
    {
        if (!$request->wasChanged('status') || !str_starts_with((string) $request->workflow, self::PREFIX) || $request->isPending()) {
            return;
        }
        $by = (int) ApprovalDecision::query()->where('approval_request_id', $request->id)->latest('id')->value('actor_id');
        // It is answered, so the same may be asked for again when there is a new reason to.
        ApprovalRequest::query()->whereKey($request->id)->update(['live_key' => null]);
        app(self::class)->decided((int) $request->subject_id, $request->isApproved(), $by);
    }

    private function decided(int $number, bool $agreed, int $by): void
    {
        $proposal = MatchingProposal::query()->whereKey($number)->lockForUpdate()->first();
        if ($proposal === null || $proposal->state !== ProposalState::Asked) {
            return;
        }
        $scope = $this->scopes->byId((int) $proposal->odoo_scope_id);
        $done = match (true) {
            !$agreed => ['state' => ProposalState::Refused],
            $scope === null || $by === 0 || $by === $proposal->proposed_by || $this->hasMoved($proposal) => ['state' => ProposalState::Lapsed],
            default => $this->carryOut($scope, $proposal, $by),
        };
        $proposal->fill($done + ['answered_by' => $by ?: null, 'answered_at' => now()])->save();
        if ($proposal->kind === ProposalKind::Closing && $proposal->state !== ProposalState::Done) {
            MatchingClosing::query()->withoutGlobalScopes()->whereKey($proposal->asked['closing'])->where('state', MatchingClosing::ASKED)->update(['state' => MatchingClosing::FROZEN]);
        }
        $this->trail->add(
            scopeId: (int) $proposal->odoo_scope_id, about: $this->about($proposal)[0], aboutId: $this->about($proposal)[1], what: 'answered_' . $proposal->state->value, by: $by ?: null,
            after: ['proposal' => $number, 'kind' => $proposal->kind->value, 'reference' => $proposal->reference],
        );
    }

    /** @return array<string, mixed> */
    private function carryOut(OdooScope $scope, MatchingProposal $proposal, int $by): array
    {
        return match ($proposal->kind) {
            ProposalKind::Tie => $this->carryOutTie($scope, $proposal),
            ProposalKind::Accept => $this->carryOutAccept($proposal, $by),
            ProposalKind::Correction => $this->carryOutCorrection($scope, $proposal, $by),
            ProposalKind::Limit => $this->carryOutLimit($proposal, $by),
            ProposalKind::Closing => $this->carryOutClosing($proposal, $by),
        };
    }

    /** @return array<string, mixed> */
    private function carryOutTie(OdooScope $scope, MatchingProposal $proposal): array
    {
        ['from' => $from, 'to' => $to, 'kind' => $kind, 'record' => $kept] = $proposal->asked;
        $row = RecordShares::rowOf($kept, $from);
        try {
            DB::transaction(static fn (): MatchingShare => MatchingShare::query()->create([
                'odoo_scope_id' => $scope->id, 'record_key' => RecordShares::keyOf($kind, $row), 'side' => $row->side, 'record' => mb_substr($row->reference, 0, 160), 'event_key' => Verdict::keyOf($kind, $to),
                'kind' => $kind, 'event' => $to, 'from_event' => $from, 'currency' => $row->currency, 'amount' => $proposal->asked['amount'],
                'whole' => (string) ($row->figures['whole'] ?? $row->figures[RecordShares::BEFORE] ?? $row->amount), 'odoo_matching_proposal_id' => $proposal->id, 'evidence' => $kept,
            ]));
        } catch (UniqueConstraintViolationException) {
            return ['state' => ProposalState::Lapsed];
        }
        $this->runs->afterATie($scope, $kind, $from);
        $this->runs->afterATie($scope, $kind, $to);

        return ['state' => ProposalState::Done];
    }

    /** @return array<string, mixed> */
    private function carryOutAccept(MatchingProposal $proposal, int $by): array
    {
        $case = $proposal->case()->lockForUpdate()->firstOrFail();
        $this->cases->explain($case, $case->item()->withoutGlobalScopes()->firstOrFail(), $by, $proposal->why);

        return ['state' => ProposalState::Done];
    }

    /** @return array<string, mixed> */
    private function carryOutCorrection(OdooScope $scope, MatchingProposal $proposal, int $by): array
    {
        $case = $proposal->case()->lockForUpdate()->firstOrFail();
        $item = $case->item()->withoutGlobalScopes()->firstOrFail();
        $records = array_map(static fn (array $kept) => RecordShares::rowOf($kept, $item->event), $item->evidence);
        $correction = new Correction(
            number: (int) $proposal->id, event: $item->event, currency: $item->currency, difference: (string) ($item->difference ?? $item->company_difference ?? '0'), why: $proposal->why,
            bookOn: $this->closed->firstOpenDay($scope, $item->happened_on->toDateString()), local: collect($records)->pluck('local')->filter()->first(), remote: collect($records)->pluck('remote')->filter()->first(),
            proposedBy: $proposal->proposed_by, approvedBy: $by,
        );
        foreach ($this->app->tagged(TakesCorrections::TAG) as $owner) {
            if ($owner->kind() === $item->kind && ($reference = $owner->take($scope, $correction)) !== null) {
                $this->cases->handOver($case, $by, $proposal->why, $reference);

                return ['state' => ProposalState::Done, 'taken_by' => class_basename($owner), 'reference' => mb_substr($reference, 0, 120)];
            }
        }

        return ['state' => ProposalState::WaitsForItsOwner];
    }

    /** @return array<string, mixed> */
    private function carryOutLimit(MatchingProposal $proposal, int $by): array
    {
        $this->limits->put($proposal, $by);

        return ['state' => ProposalState::Done];
    }

    /** @return array<string, mixed> */
    private function carryOutClosing(MatchingProposal $proposal, int $by): array
    {
        MatchingClosing::query()->withoutGlobalScopes()->whereKey($proposal->asked['closing'])->update(['state' => MatchingClosing::APPROVED, 'approved_by' => $by, 'approved_at' => now()]);

        return ['state' => ProposalState::Done];
    }

    private function hasMoved(MatchingProposal $proposal): bool
    {
        return match ($proposal->kind) {
            ProposalKind::Limit => false,
            ProposalKind::Closing => $this->closingHasMoved($proposal),
            ProposalKind::Tie => $this->markOf((int) $proposal->odoo_scope_id, $proposal->asked['kind'], $proposal->asked['from']) !== $proposal->mark
                || $this->markOf((int) $proposal->odoo_scope_id, $proposal->asked['kind'], $proposal->asked['to']) === null,
            ProposalKind::Accept, ProposalKind::Correction => $proposal->case?->item()->withoutGlobalScopes()->lockForUpdate()->value('mark') !== $proposal->mark,
        };
    }

    private function closingHasMoved(MatchingProposal $proposal): bool
    {
        $closing = MatchingClosing::query()->withoutGlobalScopes()->whereKey($proposal->asked['closing'])->lockForUpdate()->first();

        return $closing === null || $closing->state !== MatchingClosing::ASKED || $closing->digest !== $proposal->mark || !$this->closed->isUntouched($closing) || $this->closed->hasMovedSince($closing);
    }

    private function markOf(int $scopeId, string $kind, string $event): ?string
    {
        return MatchingItem::query()->withoutGlobalScopes()->where(['odoo_scope_id' => $scopeId, 'event_key' => Verdict::keyOf($kind, $event)])->lockForUpdate()->value('mark');
    }

    /** @throws MatchingRefused */
    private function refuseIfAnswered(MatchingCase $case): void
    {
        in_array($case->state, [CaseState::Settled, CaseState::Explained], true) && throw new MatchingRefused(translate('this_difference_was_answered_already'));
    }

    /**
     * @param array<string, mixed> $asked
     * @param string $words what the second person reads in the inbox
     * @throws MatchingRefused
     */
    private function ask(OdooScope $scope, ProposalKind $kind, ?MatchingCase $case, ?string $mark, array $asked, string $why, int $by, string $words): MatchingProposal
    {
        SecondApprover::tablesAreReady() || throw new MatchingRefused(translate('a_second_person_has_to_approve_this_and_the_approval_tables_are_missing_run_the_migrations'));
        $live = hash('sha256', self::PREFIX . implode('|', [$scope->id, $kind->value, $case?->id, json_encode(array_diff_key($asked, ['record' => true]), JSON_THROW_ON_ERROR)]));

        try {
            return DB::transaction(function () use ($scope, $kind, $case, $mark, $asked, $why, $by, $words, $live): MatchingProposal {
                $proposal = MatchingProposal::query()->create([
                    'odoo_scope_id' => $scope->id, 'odoo_matching_case_id' => $case?->id, 'kind' => $kind, 'state' => ProposalState::Asked, 'mark' => $mark, 'asked' => $asked, 'why' => $why, 'proposed_by' => $by,
                ]);
                // No amount is given to the inbox: it writes one in the money of the shop's own country, and this one may be of another.
                $request = $this->engine->open(
                    workflow: $kind->workflow(), subject: $proposal, requestedBy: $by, requestedByType: ApprovalAccess::ASKED_BY_AN_ADMIN, payload: ['words' => $words], note: "$words — $why",
                    permission: self::MODULE, country: $scope->storefrontCountry === '' ? null : $scope->storefrontCountry, liveKey: $live,
                );
                $proposal->fill(['approval_request_id' => $request?->id])->save();
                $this->trail->add(scopeId: $scope->id, about: $this->about($proposal)[0], aboutId: $this->about($proposal)[1], what: 'asked_' . $kind->value, by: $by, note: $why, after: ['proposal' => (int) $proposal->id]);

                return $proposal;
            });
        } catch (UniqueConstraintViolationException) {
            throw new MatchingRefused(translate('this_was_asked_already_and_waits_for_its_answer'));
        }
    }

    /** @return array{0: string, 1: int} */
    private function about(MatchingProposal $proposal): array
    {
        return match (true) {
            $proposal->kind === ProposalKind::Closing => [Trail::CLOSING, (int) $proposal->asked['closing']],
            $proposal->odoo_matching_case_id !== null => [Trail::CASE, (int) $proposal->odoo_matching_case_id],
            default => [Trail::SCOPE, (int) $proposal->odoo_scope_id],
        };
    }

    private function wordsOf(MatchingItem $item): string
    {
        $difference = $item->difference ?? $item->company_difference;

        return $this->words([$item->event, MatchingWords::of(group: 'state', code: $item->state->value), $difference === null ? null : amountWithCode(amount: $difference, currencyCode: $item->difference === null ? $item->company_currency : $item->currency)]);
    }

    /** @param list<string|null> $words */
    private function words(array $words): string
    {
        return mb_substr(sideBySide($words), 0, 400);
    }
}
