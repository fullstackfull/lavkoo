<?php

namespace App\Services\Storefront;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marks the rows this platform sold before it had six markets with the market it sold them in (M3-02).
 *
 * Every storefront column added for the six markets is null on every historical row, and null means "nobody has said". For a platform that
 * has only ever sold in one market the answer is known -- `gcc.storefronts.default_country` -- but writing it is not a one-line update:
 *
 *  - the tables are the largest the installation has, so it goes in **batches** by primary key and can be stopped at any batch: a batch and
 *    its line in the journal are written together or not at all;
 *  - a run has to be **repeatable**, so a batch already journalled is skipped and only rows that are still null are written;
 *  - afterwards somebody has to be able to CHECK it, so each batch is **journalled with a fingerprint** of what its rows hold before and after,
 *    and {@see verify()} recomputes them rather than trusting that the command finished;
 *  - and somebody has to be able to go BACK, so each batch says which rows it wrote and {@see undo()} empties those and no others.
 *
 * Batches can lie inside each other: a row that was left alone, or emptied again, is written by a later batch between the rows of an earlier
 * one. So a batch answers for the rows it wrote and never for its range, and a row that two batches wrote is the later one's.
 *
 * **It never guesses.** A row that already names a market is left alone -- the write is `where column is null` -- so a market added later
 * cannot be overwritten by a re-run, and a table or column that does not exist is reported as skipped rather than created. A payment that
 * recorded a market is given that one, and an order a marketplace sold is given its account's ({@see MarketOfAHistoricalRow}): the default is
 * only for a row that says nothing. It writes nothing at all unless a caller asks it to apply, and the command that calls it is dry by
 * default, names the database it is on, and refuses production unless told twice.
 */
#[Singleton]
final class SaudiBackfill
{
    public const JOURNAL = 'storefront_backfill_journal';

    /**
     * The columns a backfill fills, in the order it fills them: the order's own market first, because every other row of a sale is reached
     * through it, then the two ledgers, and the payments last because one that names no market takes the market of the order it paid for.
     *
     * A payment's key is a UUID, so its range is a range of text.
     *
     * @var array<string, array{table: string, column: string, key: string, text?: bool}>
     */
    public const TARGETS = [
        'orders' => ['table' => 'orders', 'column' => 'storefront_country', 'key' => 'id'],
        'wallet' => ['table' => 'wallet_transactions', 'column' => 'storefront_country', 'key' => 'id'],
        'loyalty' => ['table' => 'loyalty_point_transactions', 'column' => 'storefront_country', 'key' => 'id'],
        'payments' => ['table' => 'payment_requests', 'column' => 'storefront_country', 'key' => 'id', 'text' => true],
    ];

    public const BATCH = 2000;

    /** How many keys one statement names: a batch is one transaction, not one statement. */
    private const KEYS_PER_STATEMENT = 500;

    public function __construct(private readonly MarketOfAHistoricalRow $marketOf)
    {
    }

    /** The market the historical rows were sold in: the default storefront, and never a guess of this class's own. */
    public function country(): string
    {
        $configured = strtoupper(trim((string) config('gcc.storefronts.default_country')));

        return $configured !== '' ? $configured : StorefrontResolver::fromConfig()->defaultCountry();
    }

    /** Whether the journal can say which rows a batch wrote, without which nothing a run writes could be taken back. */
    public function journalNamesItsRows(): bool
    {
        return Schema::hasTable(self::JOURNAL) && Schema::hasColumn(self::JOURNAL, 'written_rows');
    }

    /**
     * What a run would do, or did, for one target: the rows with no market, the batches, and why a target is skipped.
     *
     * @return array{target: string, table: string, column: string, usable: bool, reason: ?string, rows_without_a_country: int, batches: int}
     */
    public function planFor(string $target): array
    {
        $entry = self::TARGETS[$target] ?? null;
        $shape = [
            'target' => $target,
            'table' => $entry['table'] ?? '',
            'column' => $entry['column'] ?? '',
            'usable' => false,
            'reason' => null,
            'rows_without_a_country' => 0,
            'batches' => 0,
        ];

        if ($entry === null) {
            return ['reason' => 'no such target'] + $shape;
        }

        if (!Schema::hasTable($entry['table'])) {
            return array_merge($shape, ['reason' => 'the table does not exist on this installation']);
        }

        if (!Schema::hasColumn($entry['table'], $entry['column'])) {
            return array_merge($shape, ['reason' => 'the table has no ' . $entry['column'] . ' column, so nothing can be filled']);
        }

        $rows = (int) DB::table($entry['table'])->whereNull($entry['column'])->count();

        return array_merge($shape, [
            'usable' => true,
            'rows_without_a_country' => $rows,
            'batches' => (int) ceil($rows / self::BATCH),
        ]);
    }

    /**
     * Fills one target, batch by batch, journalling each batch.
     *
     * @param bool $apply false plans and writes nothing at all, journal included; the figures are then what a run would write
     *
     * @return array{target: string, written: int, batches: int, skipped: int, reason: ?string, markets: array<string, int>, left: array<string, int>}
     */
    public function fill(string $target, string $run, bool $apply, ?int $adminId = null, ?int $batches = null): array
    {
        $plan = $this->planFor($target);
        $result = ['target' => $target, 'written' => 0, 'batches' => 0, 'skipped' => 0, 'reason' => $plan['reason'], 'markets' => [], 'left' => []];

        if (!$plan['usable']) {
            return $result;
        }

        $entry = self::TARGETS[$target];
        $refusal = $apply ? $this->whyNotUnderThisLabel(run: $run, entry: $entry) : null;

        if ($refusal !== null) {
            return array_merge($result, ['reason' => $refusal]);
        }

        $after = null;

        while ($batches === null || $result['batches'] < $batches) {
            $keys = $this->nextKeysWithNoMarket(entry: $entry, after: $after);

            if ($keys === []) {
                break;
            }

            $after = $keys[array_key_last($keys)];
            [$rows, $left] = $this->marketsOf(entry: $entry, keys: $keys);

            foreach ($left as $reason) {
                $result['left'][$reason] = ($result['left'][$reason] ?? 0) + 1;
            }

            if ($rows === []) {
                continue;
            }

            if ($apply && $this->batchIsJournalled(run: $run, entry: $entry, from: array_key_first($rows))) {
                $result['skipped']++;

                continue;
            }

            $written = $apply ? $this->writeBatch(entry: $entry, run: $run, rows: $rows, adminId: $adminId) : array_count_values($rows);

            foreach ($written as $market => $count) {
                $result['markets'][$market] = ($result['markets'][$market] ?? 0) + $count;
                $result['written'] += $count;
            }

            $result['batches']++;
        }

        return $result;
    }

    /**
     * Takes one run back: every row its batches wrote is emptied again, newest batch first, where it still holds what the batch gave it.
     *
     * A row that has been given another market since is kept, because somebody said something after this run did, and so is a row that a later
     * batch wrote, whatever it holds: it is that batch's to empty. A batch journalled before the journal named its rows is refused rather than
     * undone by its range: a range holds rows that were never this run's.
     *
     * @param list<string>|null $targets the targets to undo; every one of the run when null
     * @param bool $apply false counts what would be emptied and writes nothing
     *
     * @return array{batches: int, emptied: int, kept: int, refused: list<string>}
     */
    public function undo(string $run, bool $apply, ?int $adminId = null, ?int $batches = null, ?array $targets = null): array
    {
        $result = ['batches' => 0, 'emptied' => 0, 'kept' => 0, 'refused' => []];

        if (!$this->journalNamesItsRows()) {
            return array_merge($result, ['refused' => ['the journal does not name the rows a batch wrote, so there is no way back to follow']]);
        }

        $tables = array_map(static fn (string $target): string => self::TARGETS[$target]['table'], $targets ?? array_keys(self::TARGETS));
        $lines = DB::table(self::JOURNAL)->where('run', $run)->whereNull('undone_at')->whereIn('table_name', $tables)->orderByDesc('id')->pluck('id');

        foreach ($lines as $line) {
            if ($batches !== null && $result['batches'] >= $batches) {
                break;
            }

            $outcome = $this->undoBatch(line: (int) $line, apply: $apply, adminId: $adminId);

            if (is_string($outcome)) {
                $result['refused'][] = $outcome;

                continue;
            }

            $result['batches']++;
            $result['emptied'] += $outcome['emptied'];
            $result['kept'] += $outcome['kept'];
        }

        return $result;
    }

    /**
     * Recomputes every journalled batch's fingerprint and compares it with what was recorded: after its undo, for a batch that was undone.
     *
     * A batch is judged by the rows it wrote. Only one journalled before the journal named its rows is judged by its range, which is all it said.
     *
     * @param bool $mark false compares and writes nothing; otherwise the journal records which batches agreed
     *
     * @return array{batches: int, agreed: int, disagreed: list<string>}
     */
    public function verify(?string $run = null, bool $mark = true): array
    {
        if (!Schema::hasTable(self::JOURNAL)) {
            return ['batches' => 0, 'agreed' => 0, 'disagreed' => []];
        }

        $lines = DB::table(self::JOURNAL)->when($run !== null, fn ($query) => $query->where('run', $run))->orderBy('id')->pluck('id');
        $disagreed = [];

        foreach ($lines as $line) {
            $batch = DB::table(self::JOURNAL)->where('id', $line)->first();
            $difference = $this->differenceOf($batch);

            if ($difference !== null) {
                $disagreed[] = $this->nameOf($batch) . ': ' . $difference;
            } elseif ($mark) {
                DB::table(self::JOURNAL)->where('id', $batch->id)->update(['verified' => true, 'updated_at' => now()]);
            }
        }

        return ['batches' => $lines->count(), 'agreed' => $lines->count() - count($disagreed), 'disagreed' => $disagreed];
    }

    /** What no longer reads as the batch left it, in words, or null when it all does. */
    private function differenceOf(object $batch): ?string
    {
        if (!Schema::hasTable($batch->table_name) || !Schema::hasColumn($batch->table_name, $batch->column_name)) {
            return 'the column is gone';
        }

        $entry = $this->entryOf($batch);
        $written = $this->rowsWrittenBy($batch);

        if ($written === null) {
            $now = $this->fingerprintOfRange(entry: $entry, from: $this->from($batch), to: $this->to($batch));

            return $now === $batch->fingerprint_after ? null : $this->fingerprintsDiffer(recorded: $batch->fingerprint_after, now: $now);
        }

        $isUndone = $batch->undone_at !== null;
        $left = $isUndone ? array_fill_keys(array_diff($this->keysOf($written), $this->rowsKeptBy($batch)), '') : $this->marketByRow($written);
        // What a later batch wrote is asked of that batch; here it counts as what this one left there.
        $held = array_intersect_key($left, $this->rowsWrittenAfter(batch: $batch, entry: $entry)) + $this->marketsHeldBy(entry: $entry, keys: array_keys($left));
        $recorded = (string) ($isUndone ? $batch->fingerprint_undone : $batch->fingerprint_after);
        $now = $this->fingerprintOfRows(entry: $entry, held: $held);

        if ($now === $recorded) {
            return null;
        }

        $changed = count(array_filter($left, static fn (string $market, int|string $key): bool => ($held[$key] ?? null) !== $market, ARRAY_FILTER_USE_BOTH));

        return $changed === 0
            ? $this->fingerprintsDiffer(recorded: $recorded, now: $now)
            : sprintf(
                '%d of the %d rows no longer hold what the batch left there (left %s; they hold %s)',
                $changed,
                count($left),
                $this->counted($left),
                $this->counted($held + array_fill_keys(array_keys($left), 'no row')),
            );
    }

    private function fingerprintsDiffer(string $recorded, string $now): string
    {
        return sprintf('recorded %s, reads %s', substr($recorded, 0, 12), substr($now, 0, 12));
    }

    /** @param array<int|string, string> $markets the market of each row, '' for one that names none */
    private function counted(array $markets): string
    {
        $counts = array_count_values(array_map(static fn (string $market): string => $market === '' ? 'no market' : $market, $markets));
        ksort($counts);

        return implode(', ', array_map(static fn (string $market, int $count): string => "{$market} {$count}", array_keys($counts), $counts));
    }

    /** Why this run may not write this target, or null. Said in words, because a run that stops for a reason has not finished. */
    private function whyNotUnderThisLabel(string $run, array $entry): ?string
    {
        if (!Schema::hasTable(self::JOURNAL)) {
            return null;
        }

        if (!Schema::hasColumn(self::JOURNAL, 'written_rows')) {
            return $this->hasTextKey($entry) ? 'the journal cannot hold the range of a text key yet; run its migration first' : null;
        }

        $undone = DB::table(self::JOURNAL)
            ->where('run', $run)
            ->where('table_name', $entry['table'])
            ->where('column_name', $entry['column'])
            ->whereNotNull('undone_at')
            ->exists();

        return $undone ? "run '{$run}' has been undone here, and its lines say so; fill it again under another --run label" : null;
    }

    /** @return list<int|string> the next keys with no market, in the order the database itself keeps them */
    private function nextKeysWithNoMarket(array $entry, int|string|null $after): array
    {
        return DB::table($entry['table'])
            ->whereNull($entry['column'])
            ->when($after !== null, static fn ($query) => $query->where($entry['key'], '>', $after))
            ->orderBy($entry['key'])
            ->limit(self::BATCH)
            ->pluck($entry['key'])
            ->map(fn (mixed $key): int|string => $this->hasTextKey($entry) ? (string) $key : (int) $key)
            ->all();
    }

    /**
     * The market each of these rows is to be given, in key order, and the reasons of the ones that are to be left alone.
     *
     * @param list<int|string> $keys
     *
     * @return array{0: array<int|string, string>, 1: array<int|string, string>}
     */
    private function marketsOf(array $entry, array $keys): array
    {
        $default = $this->country();
        $said = $this->marketOf->of(table: $entry['table'], keys: $keys, default: $default);
        $rows = [];

        foreach ($keys as $key) {
            if (!isset($said['left'][$key])) {
                $rows[$key] = $said['markets'][$key] ?? $default;
            }
        }

        return [$rows, $said['left']];
    }

    /**
     * One batch and its line in the journal, together: a run that is stopped between the two would leave rows nobody could account for.
     *
     * @param array<int|string, string> $rows the market of each row, in key order
     *
     * @return array<string, int> the rows written, by market
     */
    private function writeBatch(array $entry, string $run, array $rows, ?int $adminId): array
    {
        return DB::transaction(function () use ($entry, $run, $rows, $adminId): array {
            $rows = $this->stillNamingNoMarket(entry: $entry, rows: $rows);

            if ($rows === []) {
                return [];
            }

            $from = array_key_first($rows);
            $to = array_key_last($rows);
            $keysOf = $this->keysByMarket(entry: $entry, rows: $rows);
            $fingerprint = $this->journalNamesItsRows()
                ? fn (): string => $this->fingerprintOfRows(entry: $entry, held: $this->marketsHeldBy(entry: $entry, keys: array_keys($rows)))
                : fn (): string => $this->fingerprintOfRange(entry: $entry, from: $from, to: $to);
            $before = $fingerprint();
            $written = array_map(static fn (): int => 0, $keysOf);

            foreach ($keysOf as $market => $keys) {
                foreach (array_chunk($keys, self::KEYS_PER_STATEMENT) as $chunk) {
                    $written[$market] += DB::table($entry['table'])
                        ->whereNull($entry['column'])
                        ->whereIn($entry['key'], $chunk)
                        ->update([$entry['column'] => $market]);
                }
            }

            if (Schema::hasTable(self::JOURNAL)) {
                DB::table(self::JOURNAL)->insert([
                    'run' => $run,
                    'table_name' => $entry['table'],
                    'column_name' => $entry['column'],
                    'country' => $this->country(),
                    ...$this->rangeColumns(entry: $entry, from: $from, to: $to),
                    'rows_without_a_country' => count($rows),
                    'rows_written' => array_sum($written),
                    'fingerprint_before' => $before,
                    'fingerprint_after' => $fingerprint(),
                    'verified' => false,
                    'applied_by' => $adminId,
                    'created_at' => now(),
                    'updated_at' => now(),
                    ...($this->journalNamesItsRows() ? ['written_rows' => json_encode($keysOf)] : []),
                ]);
            }

            return $written;
        });
    }

    /**
     * The rows nobody else has said anything about since they were read, held until the batch is written: a row the line names is a row this
     * batch wrote, or an undo would empty what somebody else put there.
     *
     * @param array<int|string, string> $rows
     *
     * @return array<int|string, string>
     */
    private function stillNamingNoMarket(array $entry, array $rows): array
    {
        $silent = [];

        foreach (array_chunk(array_keys($rows), self::KEYS_PER_STATEMENT) as $chunk) {
            $keys = $this->hasTextKey($entry) ? array_map('strval', $chunk) : $chunk;
            $silent += DB::table($entry['table'])
                ->whereIn($entry['key'], $keys)
                ->whereNull($entry['column'])
                ->lockForUpdate()
                ->pluck($entry['key'])
                ->flip()
                ->all();
        }

        return array_intersect_key($rows, $silent);
    }

    /** @return array{emptied: int, kept: int}|string what was emptied, or why this batch cannot be undone */
    private function undoBatch(int $line, bool $apply, ?int $adminId): array|string
    {
        return DB::transaction(function () use ($line, $apply, $adminId): array|string {
            $batch = DB::table(self::JOURNAL)->where('id', $line)->when($apply, static fn ($query) => $query->lockForUpdate())->first();
            $name = $this->nameOf($batch);

            if ($batch->undone_at !== null) {
                return $name . ': already undone';
            }

            $written = $this->rowsWrittenBy($batch);

            if ($written === null) {
                return $name . ': journalled before the journal named the rows a batch wrote, so it is left as it is';
            }

            if (!Schema::hasTable($batch->table_name) || !Schema::hasColumn($batch->table_name, $batch->column_name)) {
                return $name . ': the column is gone';
            }

            $entry = $this->entryOf($batch);
            $own = $this->rowsStillOf(batch: $batch, entry: $entry, written: $written, locked: $apply);
            $kept = array_values(array_diff($this->keysOf($written), $own));

            if ($apply) {
                foreach (array_chunk($own, self::KEYS_PER_STATEMENT) as $chunk) {
                    DB::table($entry['table'])->whereIn($entry['key'], $chunk)->update([$entry['column'] => null]);
                }

                DB::table(self::JOURNAL)->where('id', $line)->update([
                    'rows_emptied' => count($own),
                    'kept_rows' => json_encode($kept),
                    'fingerprint_undone' => $this->fingerprintOfRows(entry: $entry, held: $this->marketsHeldBy(entry: $entry, keys: $own)),
                    'undone_by' => $adminId,
                    'undone_at' => now(),
                    'verified' => false,
                    'updated_at' => now(),
                ]);
            }

            return ['emptied' => count($own), 'kept' => count($kept)];
        });
    }

    /**
     * The rows of a batch that are still its own to empty: they hold what it gave them, and no later batch has written them.
     *
     * @param array<string, list<int|string>> $written
     *
     * @return list<int|string>
     */
    private function rowsStillOf(object $batch, array $entry, array $written, bool $locked): array
    {
        $given = $this->marketByRow($written);
        $held = $this->marketsHeldBy(entry: $entry, keys: array_keys($given), locked: $locked);
        $theirs = $this->rowsWrittenAfter(batch: $batch, entry: $entry);

        return array_values(array_filter(
            $this->keysOf($written),
            static fn (int|string $key): bool => ($held[$key] ?? null) === $given[$key] && !isset($theirs[$key]),
        ));
    }

    /**
     * Every row that a batch journalled after this one wrote inside its range, whichever run it belongs to and whether or not it was undone.
     *
     * @return array<int|string, true>
     */
    private function rowsWrittenAfter(object $batch, array $entry): array
    {
        [$first, $last] = $this->hasTextKey($entry) ? ['from_key', 'to_key'] : ['from_id', 'to_id'];
        $later = DB::table(self::JOURNAL)
            ->where('id', '>', $batch->id)
            ->where('table_name', $batch->table_name)
            ->where('column_name', $batch->column_name)
            ->where($first, '<=', $this->to($batch))
            ->where($last, '>=', $this->from($batch))
            ->whereNotNull('written_rows')
            ->pluck('written_rows');
        $rows = [];

        foreach ($later as $written) {
            $rows += array_fill_keys($this->keysOf((array) json_decode($written, true)), true);
        }

        return $rows;
    }

    /**
     * What these rows hold now; a row that is not there any more is not in the answer.
     *
     * @param list<int|string> $keys
     *
     * @return array<int|string, string> the market of each row, '' for one that names none
     */
    private function marketsHeldBy(array $entry, array $keys, bool $locked = false): array
    {
        $held = [];

        foreach (array_chunk($keys, self::KEYS_PER_STATEMENT) as $chunk) {
            $held += DB::table($entry['table'])
                ->whereIn($entry['key'], $this->hasTextKey($entry) ? array_map('strval', $chunk) : $chunk)
                ->when($locked, static fn ($query) => $query->lockForUpdate())
                ->pluck($entry['column'], $entry['key'])
                ->map(static fn (mixed $market): string => strtoupper((string) $market))
                ->all();
        }

        return $held;
    }

    /**
     * Which row holds which market: a count of each market would read the same after two rows had changed places.
     *
     * @param array<int|string, string> $held the market of each row
     */
    private function fingerprintOfRows(array $entry, array $held): string
    {
        ksort($held, SORT_STRING);
        $rows = array_map(static fn (int|string $key, string $market): string => $key . '=' . $market, array_keys($held), $held);

        return hash('sha256', implode('|', [$entry['table'], $entry['column'], ...$rows]));
    }

    /**
     * The shape of a range: how many rows it holds, how many of them name no market, and which markets they name. It is what a journal that
     * cannot name its rows has always recorded, and a batch written under one is still checked by it.
     */
    private function fingerprintOfRange(array $entry, int|string $from, int|string $to): string
    {
        $found = $this->foundInRange(entry: $entry, from: $from, to: $to);

        return hash('sha256', implode('|', [
            $entry['table'],
            $entry['column'],
            $from,
            $to,
            'rows:' . $found['rows'],
            'without:' . $found['without'],
            'markets:' . implode(',', $found['markets']),
        ]));
    }

    /** @return array{rows: int, without: int, markets: list<string>} */
    private function foundInRange(array $entry, int|string $from, int|string $to): array
    {
        $rows = DB::table($entry['table'])->whereBetween($entry['key'], [$from, $to]);
        $markets = (clone $rows)->whereNotNull($entry['column'])->distinct()->orderBy($entry['column'])->pluck($entry['column'])->all();

        return [
            'rows' => (clone $rows)->count(),
            'without' => (clone $rows)->whereNull($entry['column'])->count(),
            'markets' => array_map(static fn (mixed $code): string => strtoupper((string) $code), $markets),
        ];
    }

    private function batchIsJournalled(string $run, array $entry, int|string $from): bool
    {
        return Schema::hasTable(self::JOURNAL) && DB::table(self::JOURNAL)
            ->where('run', $run)
            ->where('table_name', $entry['table'])
            ->where('column_name', $entry['column'])
            ->where($this->hasTextKey($entry) ? 'from_key' : 'from_id', $from)
            ->exists();
    }

    /** @return array<string, int|string> */
    private function rangeColumns(array $entry, int|string $from, int|string $to): array
    {
        return $this->hasTextKey($entry) ? ['from_key' => $from, 'to_key' => $to] : ['from_id' => $from, 'to_id' => $to];
    }

    /**
     * @param array<int|string, string> $rows
     *
     * @return array<string, list<int|string>>
     */
    private function keysByMarket(array $entry, array $rows): array
    {
        $keys = [];

        foreach ($rows as $key => $market) {
            $keys[$market][] = $this->hasTextKey($entry) ? (string) $key : (int) $key;
        }

        ksort($keys);

        return $keys;
    }

    /** @return array<string, list<int|string>>|null the rows the batch wrote, by market, or null when its line never said */
    private function rowsWrittenBy(object $batch): ?array
    {
        return ($batch->written_rows ?? null) === null ? null : (array) json_decode($batch->written_rows, true);
    }

    /** @return list<int|string> the rows an undone batch no longer answers for, because it left them as somebody else had made them */
    private function rowsKeptBy(object $batch): array
    {
        return (array) json_decode((string) $batch->kept_rows, true);
    }

    /**
     * @param array<string, list<int|string>> $written
     *
     * @return list<int|string>
     */
    private function keysOf(array $written): array
    {
        return array_merge(...array_values($written));
    }

    /**
     * @param array<string, list<int|string>> $written
     *
     * @return array<int|string, string>
     */
    private function marketByRow(array $written): array
    {
        $markets = [];

        foreach ($written as $market => $keys) {
            $markets += array_fill_keys($keys, (string) $market);
        }

        return $markets;
    }

    private function nameOf(object $batch): string
    {
        return sprintf('%s.%s rows %s-%s', $batch->table_name, $batch->column_name, $this->from($batch), $this->to($batch));
    }

    /** @return array{table: string, column: string, key: string, text?: bool} */
    private function entryOf(object $batch): array
    {
        return ['table' => $batch->table_name, 'column' => $batch->column_name, 'key' => 'id', 'text' => ($batch->from_key ?? null) !== null];
    }

    private function from(object $batch): int|string
    {
        return $batch->from_key ?? (int) $batch->from_id;
    }

    private function to(object $batch): int|string
    {
        return $batch->to_key ?? (int) $batch->to_id;
    }

    private function hasTextKey(array $entry): bool
    {
        return $entry['text'] ?? false;
    }
}
