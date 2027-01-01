<?php

namespace App\Services\Odoo\Matching;

use App\Models\Odoo\Matching\MatchingShare;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Matching\Data\Verdict;
use Illuminate\Support\Collection;

/**
 * What part of a record belongs to which event. One transfer may pay many events and one event may be paid by many transfers, and each amount is used once.
 *
 * A share comes from the record itself (`whole` names the full amount) or from a tie two people agreed to. What is left of a record stays open under its own event.
 */
class RecordShares
{
    /** The amount of a record before parts of it were tied elsewhere. */
    public const BEFORE = 'before_ties';
    public const TIED_BY = 'tied_by';
    /** The event under which what is left of a record stays open. */
    public const REST = 'rest:';

    public static function keyOf(string $kind, MatchingRow $row): string
    {
        return hash('sha256', $kind . '|' . EventComparison::recordOf($row));
    }

    /** Whether a record names its full amount, or is money: money is watched whether it says so or not. */
    public static function isWatched(MatchingRow $row): bool
    {
        return $row->isFinal && !isset($row->figures[self::TIED_BY]) && (isset($row->figures['whole']) || $row->side === EventComparison::BANK);
    }

    /**
     * The rows of one event with every agreed tie in its place: what was tied to it is added, what was tied away from it is taken off.
     *
     * @param list<MatchingRow> $rows
     * @param Collection<int, MatchingShare> $ties
     * @return list<MatchingRow>
     */
    public function withTies(string $kind, string $event, array $rows, Collection $ties): array
    {
        $key = Verdict::keyOf($kind, $event);
        $left = [];
        foreach ($rows as $row) {
            if (isset($row->figures[self::TIED_BY])) {
                continue;
            }
            $before = (string) ($row->figures[self::BEFORE] ?? $row->amount);
            $away = $ties->where('record_key', self::keyOf($kind, $row))->where('from_event', $event);
            $figures = array_diff_key($row->figures, [self::BEFORE => true]);
            if ($away->isEmpty()) {
                $left[] = $this->like($row, $event, $before, $figures);
                continue;
            }
            $rest = Money::of($before)->minus(Money::sum($away->pluck('amount')));
            if (!$rest->isZero()) {
                $left[] = $this->like($row, $event, $rest->toStorage(), $this->partOf($figures, $rest, $before) + [self::BEFORE => $before]);
            }
        }
        foreach ($ties->where('event_key', $key) as $tie) {
            $left[] = $this->tied($tie, $event);
        }

        return $left;
    }

    /** @param list<string> $eventKeys @param list<string> $recordKeys @return Collection<int, MatchingShare> */
    public function ties(OdooScope $scope, array $eventKeys, array $recordKeys): Collection
    {
        $ties = MatchingShare::query()->where('odoo_scope_id', $scope->id)->whereNotNull('odoo_matching_proposal_id');

        return collect([['event_key', $eventKeys], ['record_key', $recordKeys]])
            ->flatMap(static fn (array $by): Collection => collect(array_chunk($by[1], 500))->flatMap(static fn (array $keys): Collection => (clone $ties)->whereIn($by[0], $keys)->get()))
            ->unique('id')->values();
    }

    /**
     * Records that were used for more than they are, by the name {@see EventComparison::recordOf()} gives them, with their whole.
     *
     * @param array<string, list<MatchingRow>> $events the rows of every event that was read, by event
     * @return array<string, string>
     */
    public function overused(OdooScope $scope, string $kind, array $events): array
    {
        $used = [];
        foreach ($events as $event => $rows) {
            foreach ($this->oncePerRecord($rows) as $row) {
                if ($row->side === EventComparison::SHOP || !$row->isFinal || isset($row->figures[self::TIED_BY])) {
                    continue;
                }
                $name = EventComparison::recordOf($row);
                $used[$name] ??= ['whole' => (string) ($row->figures['whole'] ?? $row->figures[self::BEFORE] ?? $row->amount), 'watched' => self::isWatched($row), 'events' => []];
                $used[$name]['events'][Verdict::keyOf($kind, (string) $event)] = $row->amount;
            }
        }
        $watched = array_filter($used, static fn (array $record): bool => $record['watched']);
        $names = [];
        foreach (array_keys($watched) as $name) {
            $names[hash('sha256', $kind . '|' . $name)] = $name;
        }
        foreach (array_chunk(array_keys($names), 500) as $keys) {
            foreach (MatchingShare::query()->where('odoo_scope_id', $scope->id)->whereIn('record_key', $keys)->get(['record_key', 'event_key', 'amount']) as $share) {
                $used[$names[$share->record_key]]['events'][$share->event_key] ??= $share->amount;
            }
        }

        return array_map(static fn (array $record): string => $record['whole'], array_filter($used, static function (array $record): bool {
            return count($record['events']) > 1 && Money::sum($record['events'])->abs()->compareTo(Money::of($record['whole'])->abs()) > 0;
        }));
    }

    /**
     * Keeps what a whole record gives to this event. What it no longer gives is taken back, since the record itself was read again.
     *
     * @param list<MatchingRow> $rows
     */
    public function keep(OdooScope $scope, string $kind, string $event, array $rows): void
    {
        if (str_starts_with($event, self::REST)) {
            return;
        }
        $key = Verdict::keyOf($kind, $event);
        $kept = [];
        foreach ($this->oncePerRecord($rows) as $row) {
            if (self::isWatched($row)) {
                $kept[] = [
                    'odoo_scope_id' => $scope->id, 'record_key' => self::keyOf($kind, $row), 'event_key' => $key, 'side' => $row->side, 'record' => mb_substr($row->reference, 0, 160), 'kind' => $kind, 'event' => $event,
                    'currency' => $row->currency, 'amount' => Money::of($row->amount)->toStorage(), 'whole' => Money::of((string) ($row->figures['whole'] ?? $row->figures[self::BEFORE] ?? $row->amount))->toStorage(),
                ];
            }
        }
        MatchingShare::query()->where('odoo_scope_id', $scope->id)->where('event_key', $key)->whereNull('odoo_matching_proposal_id')->whereNotIn('record_key', array_column($kept, 'record_key'))->delete();
        if ($kept !== []) {
            MatchingShare::query()->upsert($kept, ['odoo_scope_id', 'record_key', 'event_key'], ['amount', 'whole', 'currency', 'record']);
        }
    }

    /**
     * What the records that name their whole do not give to any event: an event of its own for each, because it is open. What people tied is taken off by
     * {@see withTies()}, as it is from every other event.
     *
     * @param array<string, list<MatchingRow>> $events
     * @return array<string, list<MatchingRow>>
     */
    public function rests(OdooScope $scope, string $kind, array $events): array
    {
        $wholes = [];
        foreach ($events as $rows) {
            foreach ($rows as $row) {
                if (isset($row->figures['whole']) && self::isWatched($row)) {
                    $wholes[self::keyOf($kind, $row)] = $row;
                }
            }
        }
        $rests = [];
        foreach (array_chunk($wholes, 500, preserve_keys: true) as $some) {
            $sums = MatchingShare::query()->where('odoo_scope_id', $scope->id)->whereNull('odoo_matching_proposal_id')->whereIn('record_key', array_keys($some))->get(['record_key', 'amount'])->groupBy('record_key');
            foreach ($some as $key => $row) {
                $whole = Money::of((string) $row->figures['whole']);
                $rest = $whole->minus(Money::sum(($sums[$key] ?? collect())->pluck('amount')));
                if (!$rest->isZero() && $rest->isNegative() === $whole->isNegative()) {
                    $event = self::restEvent($row);
                    $rests[$event] = [$this->like($row, $event, $rest->toStorage(), $this->partOf(['company_amount' => null] + $row->figures, $rest, $whole->toStorage()))];
                }
            }
        }

        return $rests;
    }

    public static function restEvent(MatchingRow $row): string
    {
        return self::REST . str_replace('|', ':', EventComparison::recordOf($row));
    }

    /** @param list<MatchingRow> $rows @return array<string, MatchingRow> */
    private function oncePerRecord(array $rows): array
    {
        $once = [];
        foreach ($rows as $row) {
            $once[EventComparison::recordOf($row)] ??= $row;
        }

        return $once;
    }

    /** @param array<string, mixed> $figures @return array<string, mixed> only what a part of a record still says of itself, in its measure */
    private function partOf(array $figures, Money $part, string $whole): array
    {
        $kept = array_intersect_key($figures, array_flip(['company', 'party', 'due_on', 'whole']));
        foreach (['company_amount', 'exchange'] as $name) {
            if (isset($figures[$name]) && !Money::of($whole)->isZero()) {
                $kept[$name] = Money::of((string) $figures[$name])->times($part)->dividedBy($whole)->toStorage();
            }
        }

        return $kept;
    }

    /** @param array<string, mixed> $figures */
    private function like(MatchingRow $row, string $event, string $amount, array $figures): MatchingRow
    {
        return new MatchingRow(side: $row->side, event: $event, reference: $row->reference, currency: $row->currency, amount: $amount, happenedOn: $row->happenedOn, figures: $figures, local: $row->local, remote: $row->remote, isFinal: $row->isFinal);
    }

    private function tied(MatchingShare $tie, string $event): MatchingRow
    {
        $row = self::rowOf($tie->evidence, $event);
        $before = (string) ($row->figures[self::BEFORE] ?? $row->amount);

        return $this->like($row, $event, $tie->amount, $this->partOf($row->figures, Money::of($tie->amount), $before) + [self::TIED_BY => (string) $tie->odoo_matching_proposal_id]);
    }

    /** A record as it was kept with its event. @param array<string, mixed> $kept */
    public static function rowOf(array $kept, string $event): MatchingRow
    {
        return new MatchingRow(
            side: $kept['side'], event: $event, reference: $kept['reference'], currency: $kept['currency'], amount: $kept['amount'], happenedOn: $kept['on'], figures: $kept['figures'] ?? [],
            local: isset($kept['local']) ? new LocalRef(type: $kept['local']['type'], id: $kept['local']['id'], line: $kept['local']['line'] ?? '') : null,
            remote: isset($kept['remote']) ? new RemoteRef(model: $kept['remote']['model'], id: (int) $kept['remote']['id']) : null, isFinal: $kept['final'],
        );
    }
}
