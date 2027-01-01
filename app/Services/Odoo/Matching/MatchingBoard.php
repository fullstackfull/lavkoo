<?php

namespace App\Services\Odoo\Matching;

use App\Enums\Odoo\Matching\CaseState;
use App\Enums\Odoo\MatchState;
use App\Models\Odoo\Matching\MatchingItem;
use App\Models\Odoo\Matching\MatchingRef;
use App\Models\Odoo\Matching\MatchingRun;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\OdooScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The list of differences, what they come to, and how much of what was compared agrees. */
class MatchingBoard
{
    public const OPEN = 'open';
    public const WAITING = 'waiting';
    public const EXPLAINED = 'explained';
    public const UNSEEN = 'unseen';
    public const AGREES = 'agrees';
    /** What the list can be asked to show; the first is shown when nobody asks. */
    public const SHOWN = [self::OPEN, self::WAITING, self::EXPLAINED, self::UNSEEN, self::AGREES];
    public const ORDERS = ['weight', 'amount', 'age'];
    private const ON_A_PAGE = 25;

    public function lastRun(OdooScope $scope): ?MatchingRun
    {
        return MatchingRun::query()->where('odoo_scope_id', $scope->id)->whereIn('state', [MatchingRun::WHOLE, MatchingRun::WITH_GAPS])->with('reads')->latest('id')->first();
    }

    /** @param array{shown: string, kind: ?string, person: ?int, order: string} $asked @return LengthAwarePaginator<int, MatchingItem> */
    public function page(OdooScope $scope, array $asked): LengthAwarePaginator
    {
        return $this->inOrder($this->shown($scope, $asked), $asked['order'])->with(['case.person'])->paginate(perPage: self::ON_A_PAGE)->withQueryString();
    }

    /** @return array<string, int> */
    public function counts(OdooScope $scope): array
    {
        return array_combine(self::SHOWN, array_map(fn (string $shown): int => $this->shown($scope, ['shown' => $shown, 'kind' => null, 'person' => null])->count(), self::SHOWN));
    }

    /**
     * What the open differences come to, by currency: all of them together without their signs, and what is left when they are set against each other. The second
     * alone would hide five too much behind five too little.
     *
     * @return list<array{currency: string, count: int, apart: string, together: string}>
     */
    public function sums(OdooScope $scope): array
    {
        $sums = [];
        $open = $this->shown($scope, ['shown' => self::OPEN, 'kind' => null, 'person' => null])->toBase()->select(['odoo_matching_items.id', 'odoo_matching_items.currency', 'odoo_matching_items.difference']);
        foreach ($open->lazyById(1000, 'odoo_matching_items.id', 'id') as $item) {
            $sum = $sums[$item->currency] ?? ['count' => 0, 'apart' => Money::zero(), 'together' => Money::zero()];
            $difference = Money::of($item->difference ?? 0);
            $sums[$item->currency] = ['count' => $sum['count'] + 1, 'apart' => $sum['apart']->plus($difference->abs()), 'together' => $sum['together']->plus($difference)];
        }
        ksort($sums);

        return array_map(static fn (string $currency, array $sum): array => ['currency' => $currency, 'count' => $sum['count'], 'apart' => $sum['apart']->toStorage(), 'together' => $sum['together']->toStorage()], array_keys($sums), $sums);
    }

    /** @return list<string> */
    public function kinds(OdooScope $scope): array
    {
        return MatchingItem::query()->where('odoo_scope_id', $scope->id)->distinct()->orderBy('kind')->pluck('kind')->all();
    }

    /** Every event of a period, for a file. @return Builder<MatchingItem> */
    public function ofPeriod(OdooScope $scope, MatchingPeriod $period): Builder
    {
        return MatchingItem::query()->where('odoo_scope_id', $scope->id)->whereDate('happened_on', '>=', $period->from)->whereDate('happened_on', '<=', $period->until)->with('case.person');
    }

    /** From a record on either side to the events that speak of it. @return Collection<int, MatchingItem> */
    public function speakingOf(string $type, string $record, array $scopeIds, int $most = 50): Collection
    {
        return MatchingItem::query()->whereIn('odoo_scope_id', $scopeIds)
            ->whereHas('refs', static fn (Builder $refs) => $refs->where(['type' => $type, 'record' => $record])->whereIn('odoo_scope_id', $scopeIds))
            ->with('case')->orderByDesc('happened_on')->orderBy('id')->limit($most)->get();
    }

    /** The kinds of record the way back can be asked for. @param list<int> $scopeIds @return list<string> */
    public function types(array $scopeIds): array
    {
        return MatchingRef::query()->whereIn('odoo_scope_id', $scopeIds)->distinct()->orderBy('type')->pluck('type')->all();
    }

    /** @param array{shown: string, kind: ?string, person: ?int} $asked @return Builder<MatchingItem> */
    private function shown(OdooScope $scope, array $asked): Builder
    {
        $items = MatchingItem::query()->select('odoo_matching_items.*')->where('odoo_matching_items.odoo_scope_id', $scope->id)
            ->leftJoin('odoo_matching_cases', 'odoo_matching_cases.odoo_matching_item_id', '=', 'odoo_matching_items.id');
        match ($asked['shown']) {
            self::WAITING => $items->where('odoo_matching_cases.state', CaseState::Waiting->value),
            self::EXPLAINED => $items->where('odoo_matching_cases.state', CaseState::Explained->value),
            self::UNSEEN => $items->where('odoo_matching_items.state', MatchState::NoEvidence->value)->where('odoo_matching_items.is_pending', false),
            self::AGREES => $items->whereIn('odoo_matching_items.state', [MatchState::Matched->value, MatchState::MatchedWithinRounding->value]),
            default => $items->whereIn('odoo_matching_cases.state', [CaseState::Open->value, CaseState::HandedOver->value]),
        };

        return $items->when($asked['kind'], static fn (Builder $some, string $kind) => $some->where('odoo_matching_items.kind', $kind))
            ->when($asked['person'], static fn (Builder $some, int $person) => $some->where('odoo_matching_cases.assigned_to', $person));
    }

    /** @param Builder<MatchingItem> $items @return Builder<MatchingItem> */
    private function inOrder(Builder $items, string $order): Builder
    {
        $bySize = 'ABS(COALESCE(odoo_matching_items.company_difference, odoo_matching_items.difference, 0)) DESC';
        match ($order) {
            'amount' => $items->orderByRaw($bySize),
            'age' => $items->orderBy('odoo_matching_items.happened_on'),
            default => $items->orderByDesc('odoo_matching_cases.weight')->orderByRaw($bySize),
        };

        return $items->orderBy('odoo_matching_items.id');
    }
}
