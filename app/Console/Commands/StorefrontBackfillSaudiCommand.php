<?php

namespace App\Console\Commands;

use App\Services\Storefront\SaudiBackfill;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Marks the rows sold before this platform had six markets with the market they were sold in, in batches, journalled and checkable (M3-02).
 *
 * The storefront columns added for the six markets are null on every historical row, and null means "nobody has said". For a platform that
 * has only ever sold in one market the answer is `gcc.storefronts.default_country` -- but a one-line update over the largest tables of the
 * installation is not how that answer is written, so this runs in batches, journals each one with a fingerprint of its range before and
 * after, skips what a previous run already did, and can be checked afterwards with `--verify` instead of being believed.
 *
 *  - **Dry by default.** Without `--apply` it prints the plan and writes nothing, journal included.
 *  - **It refuses production unless told twice.** `--apply` in production needs `--allow-production`, because the owner's own rule is that a
 *    data migration is rehearsed on a copy first (charter section 4).
 *  - **It never overwrites a market.** Every write is `where the column is null`, so a row that already names one -- including one a market
 *    added later wrote -- is left exactly as it is, and a re-run is safe.
 *  - **It creates nothing.** A table or column that does not exist is reported as skipped, which is how the report says that payments have
 *    no storefront column on this head rather than leaving that gap unsaid.
 */
class StorefrontBackfillSaudiCommand extends Command
{
    protected $signature = 'gcc:storefront:backfill-saudi
        {--apply : write the rows; without it nothing is written and the plan is printed}
        {--run=saudi-baseline : a label for this run, so two runs of different scopes are told apart in the journal}
        {--target=* : which targets to fill (orders, wallet, loyalty, payments); all of them when left out}
        {--batches= : stop after this many batches per target, for a rehearsal that does not have to finish}
        {--admin= : the id of the operator recorded on each journalled batch}
        {--verify : write nothing; recompute every journalled batch of this run and compare it with what was recorded}
        {--allow-production : needed as well as --apply to run in the production environment}';

    protected $description = "Marks historical orders, wallet and loyalty rows with the market they were sold in, in journalled batches; dry unless --apply, and checkable with --verify";

    public function handle(SaudiBackfill $backfill): int
    {
        $run = trim((string) $this->option('run')) ?: 'saudi-baseline';

        if ($this->option('verify')) {
            return $this->verify(backfill: $backfill, run: $run);
        }

        $apply = (bool) $this->option('apply');

        if ($apply && app()->environment('production') && !$this->option('allow-production')) {
            $this->error('Refusing to write in production without --allow-production. A data migration is rehearsed on a copy of the database first (charter section 4).');

            return self::FAILURE;
        }

        if ($apply && !Schema::hasTable(SaudiBackfill::JOURNAL)) {
            $this->error('The journal table does not exist, so a run could not be resumed or checked afterwards. Run the migration for ' . SaudiBackfill::JOURNAL . ' first.');

            return self::FAILURE;
        }

        $targets = $this->targets();

        if ($targets === []) {
            $this->error('No such target. The targets are: ' . implode(', ', array_keys(SaudiBackfill::TARGETS)) . '.');

            return self::FAILURE;
        }

        $batches = $this->option('batches') === null ? null : max(1, (int) $this->option('batches'));
        $admin = $this->option('admin') === null ? null : (int) $this->option('admin');
        $rows = [];

        foreach ($targets as $target) {
            $plan = $backfill->planFor($target);
            $result = $backfill->fill(target: $target, run: $run, apply: $apply, adminId: $admin, batches: $batches);

            $rows[] = [
                $target,
                $plan['table'] . '.' . $plan['column'],
                $plan['usable'] ? (string) $plan['rows_without_a_country'] : '-',
                $plan['usable'] ? (string) $plan['batches'] : '-',
                $apply ? (string) $result['written'] : ($plan['usable'] ? 'would write ' . $plan['rows_without_a_country'] : '-'),
                $result['reason'] ?? ($plan['usable'] ? 'ready' : ''),
            ];
        }

        $this->table(['target', 'column', 'rows with no market', 'batches', $apply ? 'written' : 'plan', 'note'], $rows);
        $this->info(sprintf(
            '%s The market written is %s, from gcc.storefronts.default_country, and a row that already names a market was left alone.',
            $apply ? 'Applied.' : 'Dry run: nothing was written.',
            $backfill->country(),
        ));

        if ($apply) {
            $this->info('Check it with: php artisan gcc:storefront:backfill-saudi --verify --run=' . $run);
        }

        return self::SUCCESS;
    }

    private function verify(SaudiBackfill $backfill, string $run): int
    {
        $report = $backfill->verify(run: $run);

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
