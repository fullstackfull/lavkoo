<?php

namespace App\Services\Odoo\Matching;

use App\Enums\Odoo\Matching\ReadState;
use App\Enums\Odoo\MatchState;
use App\Models\Odoo\Matching\MatchingItem;
use App\Models\Odoo\Matching\MatchingRead;
use App\Models\Odoo\Matching\MatchingRun;
use App\Models\Odoo\Matching\MatchingSetting;
use App\Services\Odoo\Contracts\GivesRowsToMatch;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\Matching\Contracts\MayBeSwitchedOff;
use App\Services\Odoo\Matching\Contracts\SaysHowFarItRead;
use App\Services\Odoo\Matching\Data\SideRead;
use App\Services\Odoo\Matching\Data\Verdict;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reads the rows of every part and compares them, event by event. A run writes only what the matching centre itself keeps.
 *
 * Whatever breaks one off, what it wrote stands and the next goes over everything again: an event is one row, however often it is compared.
 */
class MatchingRuns
{
    /** A record of the month's last day is often answered days later, so the days around a period are read with it. */
    private const DAYS_AROUND = 10;
    private const MINUTES_OF_A_TURN = 120;
    private const EVENTS_AT_ONCE = 200;

    public function __construct(
        private readonly MatchingScopes $scopes,
        private readonly EventComparison $comparison,
        private readonly RecordShares $shares,
        private readonly RoundingLimits $limits,
        private readonly ItemBook $items,
    ) {
    }

    /**
     * @param (Closure(MatchingRun): void)|null $then what is done with the result before anybody else may compare this scope
     * @throws MatchingRefused
     */
    public function run(OdooScope $scope, string $purpose, MatchingPeriod $period, ?int $askedBy = null, ?Closure $then = null): MatchingRun
    {
        if (!$this->scopes->isOn($scope)) {
            throw new MatchingRefused(translate('matching_is_off_for_this_company'));
        }
        $turn = $this->takeATurn($scope);
        try {
            MatchingRun::query()->withoutGlobalScopes()->where(['odoo_scope_id' => $scope->id, 'state' => MatchingRun::RUNNING])->update(['state' => MatchingRun::CUT, 'finished_at' => now()]);
            $run = MatchingRun::query()->create(ItemBook::ofScope($scope) + [
                'purpose' => $purpose, 'state' => MatchingRun::RUNNING, 'period_from' => $period->from, 'period_until' => $period->until, 'timezone' => $period->timezone, 'cut_at' => now(), 'asked_by' => $askedBy,
            ]);
            $totals = [];
            $isWhole = true;
            foreach ($this->scopes->sources() as $source) {
                if ($source instanceof MayBeSwitchedOff && !$source->isOnFor($scope)) {
                    $totals[$source->kind()] = ['is_whole' => false, 'is_off' => true];
                    continue;
                }
                $totals[$source->kind()] = $this->compareKind($scope, $run, $source, $period, $turn);
                $isWhole = $totals[$source->kind()]['is_whole'] && $isWhole;
            }
            $run->fill(['state' => $isWhole && self::wasAnythingCompared($totals) ? MatchingRun::WHOLE : MatchingRun::WITH_GAPS, 'finished_at' => now(), 'totals' => $totals])->save();
            $then === null || $then($run);

            return $run;
        } finally {
            MatchingSetting::query()->where(['odoo_scope_id' => $scope->id, 'held_by' => $turn])->update(['held_by' => null, 'held_since' => null]);
        }
    }

    /**
     * Compares again what one record is the event of, straight from its sources: after a correction, or because a person asks.
     *
     * @return int how many events were compared
     */
    public function again(OdooScope $scope, LocalRef $local): int
    {
        if (!$this->scopes->isOn($scope)) {
            return 0;
        }
        $compared = 0;
        foreach ($this->scopes->sources() as $source) {
            $events = array_filter($this->byEvent($source->rowsOf($scope, $local)), fn (string $event): bool => $this->isOf($event, $local), ARRAY_FILTER_USE_KEY);
            $reads = $this->readsOfTheLastRun($scope, $source->kind());
            foreach ($events as $event => $rows) {
                $seen = [];
                foreach ($rows as $row) {
                    $seen[$row->side] = new SideRead(side: $row->side, state: ReadState::Whole);
                }
                $this->compareEvents($scope, $source, [$event => $rows], $seen + $reads, null);
                $compared++;
            }
        }

        return $compared;
    }

    /** @throws MatchingRefused where the event is a record of the other side alone, which only a whole run reads */
    public function readAgain(OdooScope $scope, MatchingItem $item): int
    {
        $this->scopes->isOn($scope) || throw new MatchingRefused(translate('matching_is_off_for_this_company'));
        [$type, $id] = explode(':', explode('#', $item->event)[0], 2) + [1 => ''];
        $compared = in_array($type, EventComparison::SIDES, true) || str_starts_with($item->event, RecordShares::REST) ? 0 : $this->again($scope, new LocalRef(type: $type, id: $id));

        return $compared ?: throw new MatchingRefused(translate('this_record_is_only_read_with_a_whole_comparison'));
    }

    /** Compares an event again from the records that are kept with it: after a tie, nothing outside has changed. */
    public function afterATie(OdooScope $scope, string $kind, string $event): void
    {
        $source = collect($this->scopes->sources())->first(static fn (GivesRowsToMatch $source): bool => $source->kind() === $kind);
        $item = MatchingItem::query()->withoutGlobalScopes()->where(['odoo_scope_id' => $scope->id, 'event_key' => Verdict::keyOf($kind, $event)])->first();
        if ($source === null || $item === null) {
            return;
        }
        $rows = array_map(static fn (array $kept): MatchingRow => RecordShares::rowOf($kept, $event), $item->evidence);
        $this->compareEvents($scope, $source, [$event => $rows], $this->readsOfTheLastRun($scope, $kind), null);
    }

    /** @return array<string, mixed> */
    private function compareKind(OdooScope $scope, MatchingRun $run, GivesRowsToMatch $source, MatchingPeriod $period, string $turn): array
    {
        $wide = new MatchingPeriod(from: CarbonImmutable::parse($period->from)->subDays(self::DAYS_AROUND)->toDateString(), until: CarbonImmutable::parse($period->until)->addDays(self::DAYS_AROUND)->toDateString(), timezone: $period->timezone);
        try {
            $events = $this->byEvent($source->rows($scope, $wide));
            $reads = $this->reads($scope, $source, $wide, $events);
        } catch (Throwable $broken) {
            // What did come may be half of it, so nothing is compared and nothing that was known is changed.
            $isHeld = $broken instanceof OdooStoppedHere;
            $isHeld || report($broken);
            $this->keepReads($run, $source, array_map(static fn (string $side): SideRead => new SideRead(side: $side, state: ReadState::NotToTheEnd, reason: mb_substr($isHeld ? $broken->reason : class_basename($broken), 0, 80)), $source->needsSides()), []);

            return ['is_whole' => false] + $this->countOf($scope, $source->kind(), $period);
        }
        $this->keepReads($run, $source, $reads, $events);
        $this->compareEvents($scope, $source, $events, $reads, (int) $run->id, $turn);
        $this->compareEvents($scope, $source, $this->shares->rests($scope, $source->kind(), $events), $reads, (int) $run->id, $turn);
        $isWhole = collect($source->needsSides())->every(static fn (string $side): bool => in_array($reads[$side]->state, [ReadState::Whole, ReadState::UntilADay], true));
        if ($isWhole) {
            $this->tellWhatIsNotThereAnyMore($scope, $source->kind(), $period, (int) $run->id);
        }

        return ['is_whole' => $isWhole] + $this->countOf($scope, $source->kind(), $period);
    }

    /**
     * @param array<string, list<MatchingRow>> $events
     * @param array<string, SideRead> $reads
     */
    private function compareEvents(OdooScope $scope, GivesRowsToMatch $source, array $events, array $reads, ?int $runId, ?string $turn = null): void
    {
        if ($events === []) {
            return;
        }
        $kind = $source->kind();
        $tied = $this->withTies($scope, $kind, $events);
        $overused = $this->shares->overused($scope, $kind, $tied);
        $limits = $this->limits->of($scope, $kind);
        $today = $this->scopes->today($scope)->toDateString();
        $currency = $this->scopes->currencyOf($scope);
        foreach (array_chunk($tied, self::EVENTS_AT_ONCE, preserve_keys: true) as $some) {
            $keys = array_map(static fn (int|string $event): string => Verdict::keyOf($kind, (string) $event), array_keys($some));
            $marks = MatchingItem::query()->withoutGlobalScopes()->where('odoo_scope_id', $scope->id)->whereIn('event_key', $keys)->pluck('mark', 'event_key');
            $unchanged = [];
            foreach ($some as $event => $rows) {
                $verdict = $rows === []
                    ? $this->comparison->tiedElsewhere($events[$event], $currency)
                    : $this->comparison->of(rows: $rows, needs: $source->needsSides(), reads: $reads, today: $today, companyCurrency: $currency, limits: $limits, overused: $overused);
                $key = Verdict::keyOf($kind, (string) $event);
                if (($marks[$key] ?? null) === $verdict->mark) {
                    $unchanged[] = $key;
                    continue;
                }
                $this->shares->keep($scope, $kind, (string) $event, $rows);
                $this->items->put($scope, $kind, $verdict, $runId);
            }
            if ($unchanged !== []) {
                MatchingItem::query()->withoutGlobalScopes()->where('odoo_scope_id', $scope->id)->whereIn('event_key', $unchanged)->update(['compared_at' => now()] + ($runId === null ? [] : ['last_run_id' => $runId]));
            }
            $turn === null || $this->stillMine($scope, $turn);
        }
    }

    /** @param array<string, list<MatchingRow>> $events @return array<string, list<MatchingRow>> */
    private function withTies(OdooScope $scope, string $kind, array $events): array
    {
        $eventKeys = $recordKeys = [];
        foreach ($events as $event => $rows) {
            $eventKeys[] = Verdict::keyOf($kind, (string) $event);
            foreach ($rows as $row) {
                $recordKeys[RecordShares::keyOf($kind, $row)] = true;
            }
        }
        $ties = $this->shares->ties($scope, $eventKeys, array_keys($recordKeys));
        foreach ($ties->isEmpty() ? [] : $events as $event => $rows) {
            $events[$event] = $this->shares->withTies($kind, (string) $event, $rows, $ties);
        }

        return $events;
    }

    /** @param iterable<MatchingRow> $rows @return array<string, list<MatchingRow>> */
    private function byEvent(iterable $rows): array
    {
        $events = [];
        foreach ($rows as $row) {
            $events[$row->event][] = $row;
        }

        return $events;
    }

    private function isOf(string $event, LocalRef $local): bool
    {
        $name = "{$local->type}:{$local->id}";

        return $event === $name || str_starts_with($event, "$name#");
    }

    /**
     * How far each side was read. A needed side that gave nothing and says nothing was not read: an empty list proves no absence.
     *
     * @param array<string, list<MatchingRow>> $events
     * @return array<string, SideRead>
     */
    private function reads(OdooScope $scope, GivesRowsToMatch $source, MatchingPeriod $period, array $events): array
    {
        $reads = [];
        foreach ($events as $rows) {
            foreach ($rows as $row) {
                $reads[$row->side] ??= new SideRead(side: $row->side, state: ReadState::Whole);
            }
        }
        foreach ($source instanceof SaysHowFarItRead ? $source->read($scope, $period) : [] as $read) {
            $reads[$read->side] = $read;
        }
        foreach ($source->needsSides() as $side) {
            $reads[$side] ??= new SideRead(side: $side, state: ReadState::NotRead, reason: 'nobody_said');
        }

        return $reads;
    }

    /** @return array<string, SideRead> */
    private function readsOfTheLastRun(OdooScope $scope, string $kind): array
    {
        $run = MatchingRead::query()->where('kind', $kind)->whereIn('odoo_matching_run_id', MatchingRun::query()->withoutGlobalScopes()->select('id')->where('odoo_scope_id', $scope->id))->max('odoo_matching_run_id');

        return $run === null ? [] : MatchingRead::query()->where(['odoo_matching_run_id' => $run, 'kind' => $kind])->get()
            ->mapWithKeys(static fn (MatchingRead $read): array => [$read->side => new SideRead(side: $read->side, state: $read->state, until: $read->read_until?->toDateString(), reason: $read->reason)])->all();
    }

    /** @param iterable<SideRead> $reads @param array<string, list<MatchingRow>> $events */
    private function keepReads(MatchingRun $run, GivesRowsToMatch $source, iterable $reads, array $events): void
    {
        $counts = array_count_values(array_merge([], ...array_map(static fn (array $rows): array => array_map(static fn (MatchingRow $row): string => $row->side, $rows), array_values($events))));
        foreach ($reads as $read) {
            $run->reads()->create([
                'kind' => $source->kind(), 'side' => $read->side, 'is_needed' => in_array($read->side, $source->needsSides(), true), 'state' => $read->state, 'read_until' => $read->until,
                'rows_read' => $counts[$read->side] ?? 0, 'reason' => $read->reason === null ? null : mb_substr($read->reason, 0, 80),
            ]);
        }
    }

    private function tellWhatIsNotThereAnyMore(OdooScope $scope, string $kind, MatchingPeriod $period, int $runId): void
    {
        MatchingItem::query()->withoutGlobalScopes()->where(['odoo_scope_id' => $scope->id, 'kind' => $kind])->whereDate('happened_on', '>=', $period->from)->whereDate('happened_on', '<=', $period->until)
            ->where(static fn ($items) => $items->whereNull('last_run_id')->orWhere('last_run_id', '!=', $runId))
            ->eachById(function (MatchingItem $item) use ($runId): void {
                $this->items->notSeenAgain($item, $runId);
            }, self::EVENTS_AT_ONCE);
    }

    /** @return array<string, int> how many events of the period stand in each state */
    private function countOf(OdooScope $scope, string $kind, MatchingPeriod $period): array
    {
        $items = MatchingItem::query()->withoutGlobalScopes()->where(['odoo_scope_id' => $scope->id, 'kind' => $kind])->whereDate('happened_on', '>=', $period->from)->whereDate('happened_on', '<=', $period->until);
        $counts = (clone $items)->where('is_pending', false)->groupBy('state')->selectRaw('state, count(*) as events')->toBase()->pluck('events', 'state')->map(static fn (int|string $events): int => (int) $events)->all();

        return ['pending' => (clone $items)->where('is_pending', true)->count()] + $counts;
    }

    /**
     * How much of what was compared agrees, rounded down so that one difference in ten thousand never reads as a hundred. Null where something that is needed was not read.
     *
     * @param array<string, mixed>|null $counts of one kind, as {@see countOf()} gave them
     */
    public static function percentage(?array $counts): ?string
    {
        if (($counts['is_whole'] ?? false) !== true) {
            return null;
        }
        $states = array_intersect_key($counts, array_flip(array_column(MatchState::cases(), 'value')));
        unset($states[MatchState::NotApplicable->value]);
        $all = array_sum($states);
        $agree = ($states[MatchState::Matched->value] ?? 0) + ($states[MatchState::MatchedWithinRounding->value] ?? 0);

        return $all === 0 ? null : number_format(intdiv($agree * 1000, $all) / 10, $agree === $all ? 0 : 1, '.', '');
    }

    /** @param array<string, array<string, mixed>> $totals */
    public static function wasAnythingCompared(array $totals): bool
    {
        return array_filter($totals, static fn (array $counts): bool => !($counts['is_off'] ?? false)) !== [];
    }

    /** One comparison at a time for each scope. A turn nobody gave back is taken after a while. */
    private function takeATurn(OdooScope $scope): string
    {
        $turn = (string) Str::uuid();
        $isMine = MatchingSetting::query()->where('odoo_scope_id', $scope->id)
            ->where(static fn ($settings) => $settings->whereNull('held_by')->orWhere('held_since', '<', now()->subMinutes(self::MINUTES_OF_A_TURN)))
            ->update(['held_by' => $turn, 'held_since' => now()]) === 1;

        return $isMine ? $turn : throw new MatchingRefused(translate('this_company_is_being_compared_right_now'));
    }

    /** @throws MatchingRefused where another run took over in the meantime */
    private function stillMine(OdooScope $scope, string $turn): void
    {
        MatchingSetting::query()->where(['odoo_scope_id' => $scope->id, 'held_by' => $turn])->exists() || throw new MatchingRefused(translate('this_company_is_being_compared_right_now'));
        MatchingSetting::query()->where(['odoo_scope_id' => $scope->id, 'held_by' => $turn])->update(['held_since' => now()]);
    }
}
