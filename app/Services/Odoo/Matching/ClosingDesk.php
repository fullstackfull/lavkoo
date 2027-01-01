<?php

namespace App\Services\Odoo\Matching;

use App\Enums\Odoo\Matching\CaseState;
use App\Enums\Odoo\MatchState;
use App\Models\Odoo\Matching\MatchingClosing;
use App\Models\Odoo\Matching\MatchingClosingItem;
use App\Models\Odoo\Matching\MatchingItem;
use App\Models\Odoo\Matching\MatchingRun;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\OdooScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Freezes a month: everything of it is compared once more, copied as it stands, and stays. Another person approves the shop's report of it, which closes nothing in
 * Odoo: the books have their own lock, and that is shown beside it.
 */
class ClosingDesk
{
    private const COPIED = [
        'event_key', 'kind', 'event', 'happened_on', 'due_on', 'state', 'reason', 'document_state', 'stock_state', 'settlement_state', 'bank_state', 'tax_state', 'currency', 'amount', 'other_amount',
        'difference', 'company_currency', 'company_amount', 'company_difference', 'odoo_matching_limit_id', 'aspects', 'evidence', 'mark', 'is_pending',
    ];

    public function __construct(
        private readonly MatchingScopes $scopes,
        private readonly MatchingRuns $runs,
        private readonly BooksOfOdoo $books,
        private readonly ProfitBridge $bridge,
        private readonly ClosedMonths $closed,
        private readonly WritesInDoubt $inDoubt,
        private readonly Trail $trail,
    ) {
    }

    /**
     * @param string $month Y-m, in the days of the company
     * @throws MatchingRefused
     */
    public function freeze(OdooScope $scope, string $month, int $by): MatchingClosing
    {
        $period = $this->scopes->month($scope, $month);
        if ($this->scopes->today($scope)->toDateString() <= $period->until) {
            throw new MatchingRefused(translate('a_month_is_frozen_after_its_last_day'));
        }
        $books = $this->books->of($scope, $period);
        $bridge = $this->bridge->of($scope, $period, $books);
        $closing = null;
        $this->runs->run(scope: $scope, purpose: MatchingRun::CLOSING, period: $period, askedBy: $by, then: function (MatchingRun $run) use ($scope, $period, $by, $books, $bridge, &$closing): void {
            $closing = $this->copy($scope, $period, $run, $by, $books, $bridge);
        });

        return $closing;
    }

    /**
     * @param array<string, mixed> $books
     * @param array<string, mixed> $bridge
     */
    private function copy(OdooScope $scope, MatchingPeriod $period, MatchingRun $run, int $by, array $books, array $bridge): MatchingClosing
    {
        return DB::transaction(function () use ($scope, $period, $run, $by, $books, $bridge): MatchingClosing {
            $before = MatchingClosing::query()->withoutGlobalScopes()->where('odoo_scope_id', $scope->id)->whereDate('period_from', $period->from);
            $version = 1 + (int) (clone $before)->max('version');
            $before->whereIn('state', [MatchingClosing::FROZEN, MatchingClosing::ASKED])->update(['state' => MatchingClosing::REPLACED]);
            $closing = MatchingClosing::query()->create(ItemBook::ofScope($scope) + [
                'period_from' => $period->from, 'period_until' => $period->until, 'timezone' => $period->timezone, 'version' => $version, 'state' => MatchingClosing::FROZEN, 'odoo_matching_run_id' => $run->id,
                'cut_at' => $run->cut_at, 'totals' => $run->totals, 'blockers' => [], 'bridge' => $bridge, 'books' => $books, 'digest' => '', 'frozen_by' => $by,
            ]);
            $this->itemsOf($scope, $period)->with('case')->chunkById(300, static function ($items) use ($closing): void {
                MatchingClosingItem::query()->insert($items->map(static fn (MatchingItem $item): array => Arr::only($item->getAttributes(), self::COPIED) + ['odoo_matching_closing_id' => $closing->id, 'case_state' => $item->case?->state->value])->all());
            });
            $closing->blockers = $this->blockers($scope, $closing, $run);
            $closing->digest = $this->closed->digestOf($closing);
            $closing->save();
            $this->trail->add(scopeId: $scope->id, about: Trail::CLOSING, aboutId: (int) $closing->id, what: 'frozen', by: $by, after: ['version' => $version, 'digest' => $closing->digest]);

            return $closing;
        });
    }

    /** @return Builder<MatchingItem> */
    private function itemsOf(OdooScope $scope, MatchingPeriod $period): Builder
    {
        return MatchingItem::query()->withoutGlobalScopes()->where('odoo_scope_id', $scope->id)->whereDate('happened_on', '>=', $period->from)->whereDate('happened_on', '<=', $period->until);
    }

    /**
     * What keeps the month from being approved. Money that is only on its way is not among them: it is told by its own number.
     *
     * @return list<array{what: string, count: int}>
     */
    private function blockers(OdooScope $scope, MatchingClosing $closing, MatchingRun $run): array
    {
        $items = $closing->items()->where('is_pending', false);
        $isAnswered = static fn ($query) => $query->whereNull('case_state')->orWhereNotIn('case_state', [CaseState::Explained->value]);
        $counts = [
            'sides_not_read' => $run->reads()->where('is_needed', true)->whereNotIn('state', ['whole', 'until_a_day'])->count(),
            'nothing_was_compared' => MatchingRuns::wasAnythingCompared($run->totals) ? 0 : 1,
            'writes_whose_end_is_unknown' => $this->inDoubt->countOf($scope),
            'differences_without_an_answer' => (clone $items)->whereIn('state', [MatchState::Duplicate, MatchState::Differs, MatchState::MissingHere, MatchState::MissingInOdoo, MatchState::Partial])->where($isAnswered)->count(),
            'money_that_is_overdue' => (clone $items)->where(['state' => MatchState::AwaitingTransfer, 'reason' => 'overdue'])->where($isAnswered)->count(),
            'events_without_evidence' => (clone $items)->where('state', MatchState::NoEvidence)->count(),
            'corrections_not_seen_yet' => (clone $items)->where('case_state', CaseState::HandedOver->value)->count(),
        ];

        return collect($counts)->filter()->map(static fn (int $count, string $what): array => ['what' => $what, 'count' => $count])->values()->all();
    }
}
