<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WorksOnTheDatabaseItNames;
use App\Services\Storefront\SaudiBackfill;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marks the rows sold before this platform had six markets with the market they were sold in, in batches, journalled and checkable (M3-02).
 *
 * The storefront columns added for the six markets are null on every historical row, and null means "nobody has said". For a platform that
 * has only ever sold in one market the answer is `gcc.storefronts.default_country` -- but a one-line update over the largest tables of the
 * installation is not how that answer is written, so this runs in batches, journals each one with the rows it wrote and a fingerprint of them
 * before and after, skips what a previous run already did, can be checked afterwards with `--verify` instead of being believed, and can
 * be taken back with `--undo`.
 *
 *  - **Dry by default.** Without `--apply` it prints the plan and writes nothing, journal included; `--undo` alone says what it would empty,
 *    and `--verify` alone compares and marks no line.
 *  - **It names the database it is on**, and refuses in every mode when the operator named another with `--expect-database`; to write, that
 *    name has to be given. A rehearsal belongs on a copy, and a copy is a connection somebody has to point at
 *    ({@see WorksOnTheDatabaseItNames}).
 *  - **It refuses production unless told twice.** Writing in production needs `--allow-production`, because the owner's own rule is that a
 *    data migration is rehearsed on a copy first (charter section 4).
 *  - **It never overwrites a market.** Every write is `where the column is null`, so a row that already names one -- including one a market
 *    added later wrote -- is left exactly as it is, and a re-run is safe. An undo empties only what the run wrote and only where it still
 *    holds that.
 *  - **It does not call every row Saudi.** A payment is given the market it recorded, or its order's; an order a marketplace sold is given its
 *    account's, and is left alone and counted when nobody can say which that is.
 *  - **It creates nothing.** A table or column that does not exist is reported as skipped.
 */
class StorefrontBackfillSaudiCommand extends Command
{
    use WorksOnTheDatabaseItNames;

    protected $signature = 'gcc:storefront:backfill-saudi
        {--apply : write the rows; without it nothing is written and the plan is printed}
        {--run=saudi-baseline : a label for this run, so two runs of different scopes are told apart in the journal}
        {--target=* : which targets to fill (orders, wallet, loyalty, payments); all of them when left out}
        {--batches= : stop after this many batches per target, for a rehearsal that does not have to finish}
        {--admin= : the id of the operator recorded on each journalled batch}
        {--verify : recompute every journalled batch of this run and compare it with what was recorded; with --apply the journal is marked as well}
        {--undo : take this run back: empty the rows it wrote that still hold what it gave them; with --apply, otherwise it says what it would do}
        {--connection= : database connection to work on (default: the application default)}
        {--expect-database= : refuse to run unless the connected database has exactly this name; --apply needs it}
        {--allow-production : needed as well as --apply to write in the production environment}';

    protected $description = 'Marks historical orders, payments, wallet and loyalty rows with the market they were sold in, in journalled batches; '
        . 'dry unless --apply, checkable with --verify and taken back with --undo';

    public function handle(SaudiBackfill $backfill): int
    {
        return $this->onTheDatabaseItNames(fn (): int => $this->work(backfill: $backfill));
    }

    private function work(SaudiBackfill $backfill): int
    {
        $this->info(sprintf("On the database '%s', over the connection '%s'.", $this->databaseTheServerNames(), DB::getDefaultConnection()));

        $run = trim((string) $this->option('run')) ?: 'saudi-baseline';

        $refusal = $this->refusalOfAnotherDatabase() ?? $this->whyItMayNotStart(backfill: $backfill);

        if ($refusal !== null) {
            $this->error($refusal);

            return self::FAILURE;
        }

        return match (true) {
            (bool) $this->option('verify') => $this->verify(backfill: $backfill, run: $run),
            (bool) $this->option('undo') => $this->undo(backfill: $backfill, run: $run),
            default => $this->fill(backfill: $backfill, run: $run),
        };
    }

    /** Everything that has to hold before a row is read, in the order an operator would have to put it right. */
    private function whyItMayNotStart(SaudiBackfill $backfill): ?string
    {
        if ($this->targets() === []) {
            return 'No such target. The targets are: ' . implode(', ', array_keys(SaudiBackfill::TARGETS)) . '.';
        }

        if (!$this->option('apply')) {
            return null;
        }

        if (app()->environment('production') && !$this->option('allow-production')) {
            return 'Refusing to write in production without --allow-production. '
                . 'A data migration is rehearsed on a copy of the database first (charter section 4).';
        }

        if (!Schema::hasTable(SaudiBackfill::JOURNAL)) {
            return 'The journal table does not exist, so a run could not be resumed or checked afterwards. '
                . 'Run the migration for ' . SaudiBackfill::JOURNAL . ' first.';
        }

        if (!$backfill->journalNamesItsRows()) {
            return 'The journal cannot say which rows a batch wrote, so a run could not be taken back. Run the migrations of '
                . SaudiBackfill::JOURNAL . ' first.';
        }

        return $this->refusalToWriteHere();
    }

    private function fill(SaudiBackfill $backfill, string $run): int
    {
        $apply = (bool) $this->option('apply');
        $rows = [];
        $left = [];
        $refused = false;

        foreach ($this->targets() as $target) {
            $plan = $backfill->planFor($target);
            $result = $backfill->fill(target: $target, run: $run, apply: $apply, adminId: $this->numberOf('admin'), batches: $this->batches());

            $rows[] = [
                $target,
                $plan['table'] . '.' . $plan['column'],
                $plan['usable'] ? (string) $plan['rows_without_a_country'] : '-',
                $plan['usable'] ? (string) $plan['batches'] : '-',
                $plan['usable'] ? ($apply ? '' : 'would write ') . $result['written'] . $this->byMarket($result['markets']) : '-',
                (string) array_sum($result['left']),
                $this->noteOf(plan: $plan, result: $result),
            ];

            $refused = $refused || ($plan['usable'] && $result['reason'] !== null);

            foreach ($result['left'] as $reason => $count) {
                $left[] = sprintf('%s: %d left alone, %s.', $target, $count, $reason);
            }
        }

        $this->table(['target', 'column', 'rows with no market', 'batches', $apply ? 'written' : 'plan', 'left alone', 'note'], $rows);

        foreach ($left as $line) {
            $this->warn($line);
        }

        $this->info(sprintf(
            '%s A row that says nothing is given %s, from gcc.storefronts.default_country, and a row that already names a market was left alone.',
            $apply ? 'Applied.' : 'Dry run: nothing was written.',
            $backfill->country(),
        ));

        if ($apply) {
            $this->info('Check it with: php artisan gcc:storefront:backfill-saudi --verify --run=' . $run);
        }

        return $refused ? self::FAILURE : self::SUCCESS;
    }

    private function undo(SaudiBackfill $backfill, string $run): int
    {
        $apply = (bool) $this->option('apply');
        $report = $backfill->undo(run: $run, apply: $apply, adminId: $this->numberOf('admin'), batches: $this->batches(), targets: $this->targets());

        $this->info(sprintf(
            '%s %d batches of run "%s": %d rows %s, %d kept because somebody or a later run has written them since.',
            $apply ? 'Undone.' : 'Dry run: nothing was written.',
            $report['batches'],
            $run,
            $report['emptied'],
            $apply ? 'emptied' : 'would be emptied',
            $report['kept'],
        ));

        foreach ($report['refused'] as $refusal) {
            $this->error($refusal);
        }

        return $report['refused'] === [] ? self::SUCCESS : self::FAILURE;
    }

    private function verify(SaudiBackfill $backfill, string $run): int
    {
        $report = $backfill->verify(run: $run, mark: (bool) $this->option('apply'));

        $this->info(sprintf('%d journalled batches of run "%s": %d agree with their fingerprint.', $report['batches'], $run, $report['agreed']));

        foreach ($report['disagreed'] as $difference) {
            $this->error($difference);
        }

        if ($report['batches'] === 0) {
            $this->warn('Nothing has been applied under this run label, so there is nothing to check.');

            return self::SUCCESS;
        }

        return $report['disagreed'] === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @param array<string, int> $markets */
    private function byMarket(array $markets): string
    {
        ksort($markets);
        $counted = array_map(static fn (string $market, int $count): string => "{$market} {$count}", array_keys($markets), $markets);

        return $counted === [] ? '' : ' (' . implode(', ', $counted) . ')';
    }

    private function noteOf(array $plan, array $result): string
    {
        if ($result['skipped'] > 0) {
            return "{$result['skipped']} batches skipped: this run already journalled their first row";
        }

        return $result['reason'] ?? ($plan['usable'] ? 'ready' : '');
    }

    private function batches(): ?int
    {
        return $this->option('batches') === null ? null : max(1, (int) $this->option('batches'));
    }

    private function numberOf(string $option): ?int
    {
        return $this->option($option) === null ? null : (int) $this->option($option);
    }

    /** @return list<string> */
    private function targets(): array
    {
        $asked = array_values(array_filter(array_map('trim', (array) $this->option('target'))));

        if ($asked === []) {
            return array_keys(SaudiBackfill::TARGETS);
        }

        return array_values(array_intersect($asked, array_keys(SaudiBackfill::TARGETS)));
    }
}
