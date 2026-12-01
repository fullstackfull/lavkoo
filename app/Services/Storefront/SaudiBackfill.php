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
 *  - the tables are the largest the installation has, so it goes in **batches** by primary key and can be stopped at any batch;
 *  - a run has to be **repeatable**, so a batch already journalled is skipped and only rows that are still null are written;
 *  - afterwards somebody has to be able to CHECK it, so each batch is **journalled with a fingerprint** of its range before and after, and
 *    {@see verify()} recomputes them rather than trusting that the command finished.
 *
 * **It never guesses.** A row that already names a market is left alone -- the write is `where column is null` -- so a market added later
 * cannot be overwritten by a re-run, and a table or column that does not exist is reported as skipped rather than created. It writes
 * nothing at all unless a caller asks it to apply, and the command that calls it is dry by default and refuses production unless told twice.
 */
#[Singleton]
final class SaudiBackfill
{
    public const JOURNAL = 'storefront_backfill_journal';

    /**
     * The columns a backfill fills, in the order it fills them: the order's own market first, because every other row of a sale is reached
     * through it, and the two ledgers after.
     *
     * `payment_requests` is listed with no column on purpose: payments have NO storefront column on this head, so the criterion's payment
     * clause cannot be filled by any command, and listing the table says so in the report instead of leaving the gap unsaid.
     *
     * @var array<string, array{table: string, column: string, key: string}>
     */
    public const TARGETS = [
        'orders' => ['table' => 'orders', 'column' => 'storefront_country', 'key' => 'id'],
        'wallet' => ['table' => 'wallet_transactions', 'column' => 'storefront_country', 'key' => 'id'],
        'loyalty' => ['table' => 'loyalty_point_transactions', 'column' => 'storefront_country', 'key' => 'id'],
        'payments' => ['table' => 'payment_requests', 'column' => 'storefront_country', 'key' => 'id'],
    ];

    public const BATCH = 2000;

    /** The market the historical rows were sold in: the default storefront, and never a guess of this class's own. */
    public function country(): string
    {
        $configured = strtoupper(trim((string) config('gcc.storefronts.default_country')));

        return $configured !== '' ? $configured : StorefrontResolver::fromConfig()->defaultCountry();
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
     * @param bool $apply false plans and writes nothing at all, journal included
     *
     * @return array{target: string, written: int, batches: int, skipped: int, reason: ?string}
     */
    public function fill(string $target, string $run, bool $apply, ?int $adminId = null, ?int $batches = null): array
    {
        $plan = $this->planFor($target);
        $result = ['target' => $target, 'written' => 0, 'batches' => 0, 'skipped' => 0, 'reason' => $plan['reason']];

        if (!$plan['usable']) {
            return $result;
        }

        $entry = self::TARGETS[$target];
        $country = $this->country();
        $journalled = $apply && Schema::hasTable(self::JOURNAL);

        while ($batches === null || $result['batches'] < $batches) {
            $ids = DB::table($entry['table'])
                ->whereNull($entry['column'])
                ->orderBy($entry['key'])
                ->limit(self::BATCH)
                ->pluck($entry['key'])
                ->all();

            if ($ids === []) {
                break;
            }

            $from = (int) min($ids);
            $to = (int) max($ids);

            if ($journalled && $this->batchIsJournalled(run: $run, entry: $entry, from: $from)) {
                $result['skipped']++;

                break;
            }

            $before = $this->fingerprintOf(entry: $entry, from: $from, to: $to);

            if (!$apply) {
                $result['batches']++;
                $result['written'] += count($ids);

                break;
            }

            $written = DB::table($entry['table'])
                ->whereNull($entry['column'])
                ->whereBetween($entry['key'], [$from, $to])
                ->update([$entry['column'] => $country]);

            $after = $this->fingerprintOf(entry: $entry, from: $from, to: $to);

            if ($journalled) {
                DB::table(self::JOURNAL)->insert([
                    'run' => $run,
                    'table_name' => $entry['table'],
                    'column_name' => $entry['column'],
                    'country' => $country,
                    'from_id' => $from,
                    'to_id' => $to,
                    'rows_without_a_country' => count($ids),
                    'rows_written' => $written,
                    'fingerprint_before' => $before,
                    'fingerprint_after' => $after,
                    'verified' => false,
                    'applied_by' => $adminId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $result['written'] += $written;
            $result['batches']++;
        }

        return $result;
    }

    /**
     * Recomputes every journalled batch's fingerprint and compares it with what was recorded.
     *
     * @return array{batches: int, agreed: int, disagreed: list<string>}
     */
    public function verify(?string $run = null): array
    {
        if (!Schema::hasTable(self::JOURNAL)) {
            return ['batches' => 0, 'agreed' => 0, 'disagreed' => []];
        }

        $batches = DB::table(self::JOURNAL)
            ->when($run !== null, fn ($query) => $query->where('run', $run))
            ->orderBy('id')
            ->get();

        $agreed = 0;
        $disagreed = [];

        foreach ($batches as $batch) {
            $entry = ['table' => $batch->table_name, 'column' => $batch->column_name, 'key' => 'id'];

            if (!Schema::hasTable($batch->table_name) || !Schema::hasColumn($batch->table_name, $batch->column_name)) {
                $disagreed[] = $batch->table_name . '.' . $batch->column_name . ': the column is gone';

                continue;
            }

            $now = $this->fingerprintOf(entry: $entry, from: (int) $batch->from_id, to: (int) $batch->to_id);

            if ($now === $batch->fingerprint_after) {
                $agreed++;

                DB::table(self::JOURNAL)->where('id', $batch->id)->update(['verified' => true, 'updated_at' => now()]);

                continue;
            }

            $disagreed[] = sprintf(
                '%s.%s rows %d-%d: recorded %s, reads %s',
                $batch->table_name,
                $batch->column_name,
                $batch->from_id,
                $batch->to_id,
                substr($batch->fingerprint_after, 0, 12),
                substr($now, 0, 12),
            );
        }

        return ['batches' => $batches->count(), 'agreed' => $agreed, 'disagreed' => $disagreed];
    }

    /**
     * The shape of one key range: how many rows it holds, how many of them still name no market, and which markets it names.
     *
     * Shape and not content: a fingerprint of every value would be a copy of the table, and what has to be checkable afterwards is that
     * this range was filled and with what -- which these three facts say, and which a later edit of a row in the range changes.
     */
    private function fingerprintOf(array $entry, int $from, int $to): string
    {
        $rows = DB::table($entry['table'])->whereBetween($entry['key'], [$from, $to]);

        $countries = (clone $rows)
            ->whereNotNull($entry['column'])
            ->distinct()
            ->orderBy($entry['column'])
            ->pluck($entry['column'])
            ->all();

        return hash('sha256', implode('|', [
            $entry['table'],
            $entry['column'],
            $from,
            $to,
            'rows:' . (clone $rows)->count(),
            'without:' . (clone $rows)->whereNull($entry['column'])->count(),
            'markets:' . implode(',', array_map(static fn (mixed $code): string => strtoupper((string) $code), $countries)),
        ]));
    }

    private function batchIsJournalled(string $run, array $entry, int $from): bool
    {
        return DB::table(self::JOURNAL)
            ->where('run', $run)
            ->where('table_name', $entry['table'])
            ->where('column_name', $entry['column'])
            ->where('from_id', $from)
            ->exists();
    }
}
