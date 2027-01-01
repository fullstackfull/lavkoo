<?php

namespace App\Services\Odoo\Matching;

use App\Enums\Odoo\Matching\Aspect;
use App\Enums\Odoo\MatchState;
use App\Models\Odoo\Matching\MatchingClosing;
use App\Models\Odoo\Matching\MatchingItem;
use App\Models\Odoo\Matching\MatchingRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Matching\Data\Verdict;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Keeps how every event stands now. Whoever compares the same records again writes nothing new. */
class ItemBook
{
    public function __construct(private readonly CaseBook $cases, private readonly Trail $trail)
    {
    }

    public function put(OdooScope $scope, string $kind, Verdict $verdict, ?int $runId): MatchingItem
    {
        return DB::transaction(function () use ($scope, $kind, $verdict, $runId): MatchingItem {
            $said = $this->said($kind, $verdict) + ['last_run_id' => $runId, 'compared_at' => now()];
            $item = $this->locked($scope, $said['event_key']);
            $markBefore = $item?->mark;
            if ($item === null) {
                try {
                    $item = DB::transaction(static fn (): MatchingItem => MatchingItem::query()->create($said + self::ofScope($scope)));
                } catch (UniqueConstraintViolationException) {
                    // Somebody compared the same event in this very moment; theirs is there and is gone over once more.
                    $item = $this->locked($scope, $said['event_key']);
                    $markBefore = $item->mark;
                }
            }
            $before = $markBefore === null ? null : self::short($item);
            $item->fill(array_filter($said, static fn (mixed $value, string $name): bool => $name !== 'last_run_id' || $value !== null, ARRAY_FILTER_USE_BOTH))->save();
            if ($markBefore !== $verdict->mark) {
                $this->keepRefs($item, $verdict);
                $this->tellClosedMonths($item);
            }
            $this->cases->follow(item: $item, before: $before, hasMoved: $markBefore !== $verdict->mark);

            return $item;
        }, attempts: 3);
    }

    /** An event a whole reading did not bring again. It is not gone: nobody speaks of it any more, and that is not agreement. */
    public function notSeenAgain(MatchingItem $item, int $runId): void
    {
        DB::transaction(function () use ($item, $runId): void {
            $item = MatchingItem::query()->whereKey($item->id)->lockForUpdate()->first();
            $before = self::short($item);
            // What was left of a record is not there any more once all of it belongs somewhere.
            [$state, $reason] = str_starts_with($item->event, RecordShares::REST) ? [MatchState::NotApplicable, 'nothing_is_left'] : [MatchState::NoEvidence, 'not_seen_again'];
            $hasMoved = $item->reason !== $reason;
            $item->fill(['state' => $state, 'reason' => $reason, 'last_run_id' => $runId, 'compared_at' => now()]);
            if ($hasMoved) {
                $item->mark = hash('sha256', "$reason|{$item->mark}");
            }
            $item->save();
            $hasMoved && $this->tellClosedMonths($item);
            $this->cases->follow(item: $item, before: $before, hasMoved: $hasMoved);
        }, attempts: 3);
    }

    /** @return array{odoo_scope_id: int, legal_entity_id: ?int, storefront_country: ?string} */
    public static function ofScope(OdooScope $scope): array
    {
        return ['odoo_scope_id' => $scope->id, 'legal_entity_id' => $scope->legalEntityId, 'storefront_country' => $scope->storefrontCountry === '' ? null : $scope->storefrontCountry];
    }

    /** @return array<string, mixed> */
    public static function short(MatchingItem $item): array
    {
        return ['state' => $item->state->value, 'reason' => $item->reason, 'currency' => $item->currency, 'amount' => $item->amount, 'other_amount' => $item->other_amount, 'difference' => $item->difference];
    }

    private function locked(OdooScope $scope, string $eventKey): ?MatchingItem
    {
        return MatchingItem::query()->where(['odoo_scope_id' => $scope->id, 'event_key' => $eventKey])->lockForUpdate()->first();
    }

    /** @return array<string, mixed> */
    private function said(string $kind, Verdict $verdict): array
    {
        $aspects = array_map(static fn ($aspect): array => $aspect->toArray(), $verdict->aspects);

        return [
            'event_key' => Verdict::keyOf($kind, $verdict->event), 'kind' => $kind, 'event' => $verdict->event, 'happened_on' => $verdict->happenedOn, 'due_on' => $verdict->dueOn,
            'state' => $verdict->state, 'reason' => $verdict->reason, 'currency' => $verdict->currency, 'amount' => $verdict->headline->amount, 'other_amount' => $verdict->headline->other,
            'difference' => $verdict->headline->difference, 'company_currency' => $verdict->companyCurrency, 'company_amount' => $verdict->headline->companyAmount,
            'company_difference' => $verdict->headline->companyDifference, 'odoo_matching_limit_id' => $verdict->headline->limitId, 'aspects' => $aspects, 'evidence' => $verdict->evidence,
            'mark' => $verdict->mark, 'is_pending' => $verdict->isPending,
        ] + collect(Aspect::cases())->mapWithKeys(static fn (Aspect $aspect): array => [$aspect->column() => $verdict->aspects[$aspect->value]->state])->all();
    }

    private function keepRefs(MatchingItem $item, Verdict $verdict): void
    {
        $refs = [];
        foreach ($verdict->evidence as $record) {
            $named = array_filter([
                isset($record['local']) ? [$record['local']['type'], $record['local']['id']] : null,
                isset($record['remote']) ? [$record['remote']['model'], (string) $record['remote']['id']] : null,
            ]);
            foreach ($named as [$type, $number]) {
                $refs["{$record['side']}|$type|$number"] = ['odoo_matching_item_id' => $item->id, 'odoo_scope_id' => $item->odoo_scope_id, 'side' => $record['side'], 'type' => $type, 'record' => $number];
            }
        }
        MatchingRef::query()->where('odoo_matching_item_id', $item->id)->delete();
        foreach (array_chunk(array_values($refs), 200) as $some) {
            MatchingRef::query()->insert($some);
        }
    }

    /** A month that was approved stays as it was; what comes to it later is written beside it, once. */
    private function tellClosedMonths(MatchingItem $item): void
    {
        $day = $item->happened_on->toDateString();
        $closings = MatchingClosing::query()->withoutGlobalScopes()->where(['odoo_scope_id' => $item->odoo_scope_id, 'state' => MatchingClosing::APPROVED])
            ->whereDate('period_from', '<=', $day)->whereDate('period_until', '>=', $day)->get(['id']);
        foreach ($closings as $closing) {
            $isAsItWasFrozen = $closing->items()->where(['event_key' => $item->event_key, 'mark' => $item->mark])->exists();
            $isAsItWasFrozen || $this->trail->addOnce(
                once: "late|{$closing->id}|{$item->event_key}|{$item->mark}", scopeId: (int) $item->odoo_scope_id, about: Trail::CLOSING, aboutId: (int) $closing->id, what: 'came_late',
                after: ['item' => $item->id, 'event' => $item->event] + self::short($item),
            );
        }
    }
}
