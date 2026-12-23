<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PrintsInspectionReports;
use App\Console\Commands\Concerns\WorksOnTheDatabaseItNames;
use App\Services\Fulfillment\Readiness\Compatibility\CompatibilityOptions;
use App\Services\Fulfillment\Readiness\Compatibility\ReadOnlyProbe;
use App\Services\Fulfillment\Readiness\Compatibility\ReadOnlyRunner;
use App\Services\Migrations\MigrationRehearsal;
use App\Services\Migrations\ReliedOnSection;
use Illuminate\Console\Command;

/**
 * Rehearses this programme's migrations on a disposable copy of the real database, one by one (`m:860`, `m:997`).
 *
 * Without `--write` it only reads: it compares the copy with what the pending migrations rely on, and exits 1 when something is missing.
 * With `--write` it makes the same comparison first and, only when nothing is missing, applies each pending migration, takes it back and
 * applies it again. It never runs in production: there is no option for that, because a rehearsal is what comes before production.
 *
 * It does not run the platform's own older migrations and it is not a bare `php artisan migrate`.
 */
class MigrationsRehearseCommand extends Command
{
    use PrintsInspectionReports;
    use WorksOnTheDatabaseItNames;

    protected $signature = 'gcc:migrations:rehearse
        {--connection= : the database connection of the disposable copy; --write needs it}
        {--expect-database= : refuse to run unless the connected database has exactly this name; --write needs it}
        {--write : apply each pending migration on the copy, take it back and apply it again (without it nothing is written)}
        {--report= : with --write, also write the report to this file, as JSON}';

    protected $description = 'Compare a disposable copy of the database with what this programme\'s pending migrations rely on, and with --write rehearse each of them on it';

    public function handle(ReadOnlyRunner $runner, ReliedOnSection $section): int
    {
        if ((bool) $this->option('write') && !$this->option('connection')) {
            $this->error('A rehearsal writes to the copy, so it has to name the connection of the copy. Pass --connection= and --expect-database=; nothing was written.');

            return self::FAILURE;
        }

        return $this->onTheDatabaseItNames(fn (): int => $this->compareAndRehearse($runner, $section));
    }

    private function compareAndRehearse(ReadOnlyRunner $runner, ReliedOnSection $section): int
    {
        $options = new CompatibilityOptions(
            connection: $this->option('connection') ?: null,
            expectDatabase: $this->option('expect-database') ?: null,
            scope: 'What this programme\'s pending migrations rely on, compared with the structure of the copy.',
        );
        $report = $runner->run($options, static fn (ReadOnlyProbe $probe): array => $section->checks($probe, $options));
        $this->printReportAsTable($report, 'This compares the structure only. A rehearsal with --write is what shows that the migrations run.');

        if ($report->hasFailures()) {
            $this->error('Nothing was written.');

            return self::FAILURE;
        }

        if (!$this->option('write')) {
            return self::SUCCESS;
        }

        $refusal = $this->refusalToWriteHere();

        if ($refusal !== null) {
            $this->error($refusal);

            return self::FAILURE;
        }

        return $this->rehearse();
    }

    private function rehearse(): int
    {
        // Resolved here and not injected: the migrator's repository asks for its connection when it is used, which is now the copy.
        $steps = app(MigrationRehearsal::class)->run(function (array $step): void {
            $this->line("{$step['result']}  {$step['migration']}  {$step['seconds']}s  " . count($step['added']) . ' change(s)' . ($step['note'] === '' ? '' : "  {$step['note']}"));
        });
        $failed = array_filter($steps, static fn (array $step): bool => $step['result'] === MigrationRehearsal::FAILED);

        if ($this->option('report')) {
            file_put_contents((string) $this->option('report'), json_encode([
                'rehearsed_at' => now()->toIso8601String(),
                'engine' => MigrationRehearsal::engine(),
                'result' => $failed === [] ? MigrationRehearsal::PASSED : MigrationRehearsal::FAILED,
                'steps' => $steps,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        }

        $this->line(count($steps) . ' migration(s) rehearsed on ' . MigrationRehearsal::engine() . ', ' . count($failed) . ' failed.');

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
