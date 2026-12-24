<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * No CI job can be stopped by its own `timeout-minutes`, because every suite it runs is bounded inside the job first (M1-16).
 *
 * ## The failure this ends
 *
 * GitHub reports a job it kills at its ceiling as **cancelled**, not failed. A cancelled job names no test, carries no failure list and
 * skips the `if: always()` steps after it, so a suite that is merely slow is indistinguishable from one that is broken, and re-running the
 * head gives the same non-answer. This workflow has been there four times: run 334 (SQLite 8.3 at the old 45-minute ceiling), run 651
 * (the strict-mode job at 110), run 679 (`Storefront tests, MySQL 8` at 60) and the sales-channel job killed at exactly 110 with
 * "Terminate orphan process: pid (php)". Each cost a round trip to find out nothing.
 *
 * ## The rule
 *
 * Every step that runs phpunit wraps it in `timeout <seconds>`, and the seconds of a job's steps plus a declared head-room fit inside that
 * job's ceiling. So the thing that stops an overrun is always the inner bound, which exits 124, prints an `::error::` line saying the run
 * named no failures, and leaves the job RED with its log and its language-file check intact. The ceiling is left as the backstop for a
 * runner that wedges below the phpunit process -- which is what a job timeout is for.
 *
 * The suites' budgets were not cut to do this: each inner bound is the ceiling the job used to have (110, 110, 110, 110 and 60 minutes),
 * and the ceilings were raised by the head-room instead. A higher ceiling costs nothing while jobs finish, and costs the head-room once
 * when one does not.
 *
 * ## What this cannot prove
 *
 * That a RUN of the workflow finished inside those bounds. That is a statement about a run on a head, it needs the CI this worktree does
 * not dispatch, and M1-16 keeps a separate criterion for it. What is checked against reality instead is the other direction: the measured
 * wall times of run 682 are asserted to be BELOW the bound of the job that produced them, so lowering a bound under a measurement, or
 * letting a measurement grow past its bound, is named here rather than discovered by a cancelled job.
 *
 * Same principle as `scripts/ci/gate-in-chunks.sh`, the local chunked runner of the whole gate: a chunk killed by its timeout is recorded
 * as TIMEOUT and never as a pass. This is that rule applied to the workflow.
 */
class CiNoJobIsCancelledByItsOwnCeilingTest extends TestCase
{
    private const WORKFLOW = '.github/workflows/ci.yml';

    /**
     * Minutes left between the sum of a job's inner bounds and its ceiling: the checkout, the PHP setup, the composer install, the
     * database service coming up, and the language-file check that runs after the suite. Measured runs spend three to five minutes there;
     * ten is the margin, and it is a constant so that lowering it is a visible decision.
     */
    private const HEAD_ROOM_MINUTES = 10;

    /**
     * The wall time of the jobs with the tightest margins, from run 682 (`45831725884`, head `c723eb2c`, success, 50 jobs, 930
     * runner-minutes in total). GitHub's `/timing` endpoint answers 0 ms for this repository, so wall time is the measurable figure.
     * The key is the job this name belongs to; the name itself is the `name:` the workflow builds for that matrix cell.
     *
     * @var array<string, array{job: string, minutes: float}>
     */
    private const MEASURED_IN_RUN_682 = [
        'Tests, SQLite (PHP 8.2)' => ['job' => 'tests-sqlite', 'minutes' => 89.7],
        'Tests, SQLite (PHP 8.3)' => ['job' => 'tests-sqlite', 'minutes' => 63.7],
        'Strict-mode tests, MariaDB 11.4.2' => ['job' => 'tests-strict-mode', 'minutes' => 82.3],
        'Storefront tests, MySQL 8' => ['job' => 'tests-mysql', 'minutes' => 57.0],
    ];

    /**
     * The same jobs re-measured in run 722 (`47140680446`, head `e4c67b54`), 40 runs later, because the figures above had gone stale
     * in the direction this class exists to catch: **`Storefront tests, MySQL 8` is not in this list, because it did not finish.** It
     * ran past the 110-minute bound it had, and the bound did exactly what the docblock above says it is for -- it stopped the run,
     * exited 124 and left a red job with a log, rather than letting the ceiling cancel it and report nothing. That is the fifth time
     * this workflow has reached a bound and the first time the bound reported.
     *
     * Two things were done about it, both recorded in the workflow's own ceiling comment: the engine is now started with the
     * per-commit fsync off, which is the whole of the measured MySQL-8-against-MariaDB gap (37m05s against 1h17m20s on this group in
     * run 715), and the bound went to 140 minutes while that is being measured. The figures below are the ones to beat when putting
     * the bound back to 110.
     *
     * @var array<string, array{job: string, minutes: float}>
     */
    private const MEASURED_IN_RUN_722 = [
        'Tests, SQLite (PHP 8.2)' => ['job' => 'tests-sqlite', 'minutes' => 62.3],
        'Tests, SQLite (PHP 8.3)' => ['job' => 'tests-sqlite', 'minutes' => 96.1],
        'Strict-mode tests, MariaDB 11.4.2' => ['job' => 'tests-strict-mode', 'minutes' => 93.5],
        'Strict-mode storefront tests, MariaDB 11.4.2' => ['job' => 'tests-strict-mode-storefront', 'minutes' => 57.7],
        'Storefront tests, MariaDB 11.4.2' => ['job' => 'tests-mysql', 'minutes' => 47.6],
    ];

    /**
     * Run 724 (`47187616928`, head `cd94fac8`), which is the run that let the raised bounds come back down. The two jobs raised in round 13
     * were raised on a promise -- put them back once TWO runs come in under the old bound -- and this is the second run for the engine matrix:
     * `Storefront tests, MySQL 8` finished in 86m34s here against 76m07s in run 723, so the matrix bound is 6600 again and this figure is the
     * one it has to stay under.
     *
     * TWO MEASUREMENTS ARE A SPREAD AND NOT A NUMBER: 76m07s and 86m34s are 14% apart on the same tuned engine, and the group grew by 32 tests
     * between them. The restored bound leaves about 23 minutes over the slower reading, which this class will report the moment a later
     * measurement eats it -- and the answer then is to split the group, not to raise the bound a second time, because the fsync gain has already
     * been taken.
     *
     * The strict-mode job is NOT in this list and keeps its raised bound: run 724 is only its first reading (93m14s, which `MEASURED_IN_RUN_722`
     * already covers at 93.5), so it is still waiting for a second one.
     *
     * @var array<string, array{job: string, minutes: float}>
     */
    private const MEASURED_IN_RUN_724 = [
        'Storefront tests, MySQL 8' => ['job' => 'tests-mysql', 'minutes' => 86.6],
    ];

    /**
     * RUN 877 (`47671416322`, head `c6bfa487`, the merge head of pull request 219) IS NOT IN A TABLE ABOVE, and for the reason run 722's
     * docblock gives for the storefront group: **both whole-suite SQLite jobs did not finish.** They reached `timeout 6600` at 25,016 of
     * 25,263 tests, 99 per cent, with no failure in either log. The bound reported it, which is the whole point of putting one inside the
     * job -- but 110 minutes is a floor on those readings and not a measurement, so recording it as one would be a figure this class then
     * compared bounds against.
     *
     * What was done about it is the answer the step's own error line names first, and NOT a second raise: `tests-sqlite` now runs the
     * suite in TWO shards, one `--filter` and one `--exclude-filter` of the same pattern, so they are complements by construction and
     * every test is in exactly one. Measured with `--list-tests` on this head: 12,655 and 12,608, which sum to the 25,263 the run
     * counted. `tests/Unit/Ci/CiTheSqliteSuiteSplitRunsEveryTestTest` holds the proof that the two are still the whole suite.
     *
     * The bounds and the ceiling are UNCHANGED -- 6600 and 130 -- because what changed is how much suite one of them has to cover. The
     * readings of the first sharded run are recorded in `MEASURED_IN_RUN_886` below; if a shard comes in near the bound, the answer is
     * to move a directory across the pattern rather than to raise it, for the same reason the engine matrix's comment gives.
     *
     * The four SQLite names in the tables above are kept as the record of what the unsharded job cost. They are keyed by display name,
     * which no cell of this matrix carries any more -- the names now end `, storefront-security-channels` or `, the-rest` -- while the
     * `job` each is checked against is still `tests-sqlite`, so they go on holding its bound honestly and nothing above them is a claim
     * about a job that runs today.
     */
    private const RUN_877_DID_NOT_FINISH = 'see the docblock';

    /**
     * RUN 886 (`47683348865`, head `764d29fb`) is the first run of the sharded job, and all four cells FINISHED and passed. The
     * readings are what the split was for: the heaviest shard is 58.1 minutes where the unsharded job did not finish inside 110.
     *
     * Read as wall times of the jobs themselves (`started_at` to `completed_at`), which is what the ceiling bounds, so they include
     * the checkout, the PHP setup and the Composer install as well as the suite -- the same basis as every table above.
     *
     * The two shards are NOT the same size, and that is the pattern and not a mistake: `storefront-security-channels` holds 12,655
     * tests of the heaviest three directories and `the-rest` 12,608 of everything else, so an equal count of tests is not an equal
     * amount of work. Both have more than 45 minutes of headroom against the 110 the bound allows, which is why no directory was
     * moved across the pattern on this reading.
     *
     * @var array<string, array{job: string, minutes: float}>
     */
    private const MEASURED_IN_RUN_886 = [
        'Tests, SQLite (PHP 8.3, storefront-security-channels)' => ['job' => 'tests-sqlite', 'minutes' => 58.1],
        'Tests, SQLite (PHP 8.2, storefront-security-channels)' => ['job' => 'tests-sqlite', 'minutes' => 52.6],
        'Tests, SQLite (PHP 8.2, the-rest)' => ['job' => 'tests-sqlite', 'minutes' => 39.6],
        'Tests, SQLite (PHP 8.3, the-rest)' => ['job' => 'tests-sqlite', 'minutes' => 35.5],
    ];

    /**
     * RUN 925 (`47734959031`, head `6f5f2129`) IS NOT IN A TABLE ABOVE, for the reason run 877's docblock gives: **the strict-mode job did
     * not finish.** `Strict-mode tests, MariaDB 11.4.2` reached its inner bound at 2h20m -- `::error::TIMEOUT after 8400s in strict mode:
     * the run named no failures, so this is not a pass`, exit 124 -- and no test failed in the log. 140 minutes is a FLOOR on that reading
     * and not a measurement of the work, so recording it as one would give this class a figure to compare bounds against that no run
     * actually produced.
     *
     * What was done about it is the remedy the step's own ceiling comment had already written down, and not a third raise: the 51 test
     * paths are now TWO matrix cells, `channels, money and catalogue` and `fulfillment, costs and the rest`, split by test method count at
     * 3,523 and 3,524 of the 7,047 `--list-tests` counted on this head. `tests/Unit/Ci/CiStrictModeSplitRunsEveryDirectoryTest` holds the
     * proof that the two lists are still disjoint and still the whole list the one cell ran.
     *
     * The bound and the ceiling go BACK DOWN -- 8400 to 6600 and 150 to 120, the pair this job had before round 13's belt -- because the
     * belt has been given back by halving the suite rather than by buying more clock. If a cell comes in near 110 the answer is to move a
     * directory across the two lists, which that guard then holds to the same union.
     *
     * The two `Strict-mode tests, MariaDB 11.4.2` readings in the tables above (82.3 and 93.5) are kept as the record of what the
     * unsplit job cost. No cell carries that display name any more -- they now end `(channels, money and catalogue)` and `(fulfillment,
     * costs and the rest)` -- while the `job` each is checked against is still `tests-strict-mode`, so they go on holding its bound
     * honestly and neither is a claim about a job that runs today.
     */
    private const RUN_925_DID_NOT_FINISH = 'see the docblock';

    /**
     * RUN 947 (`47794382812`, head `eea5897a`, the merge head of pull request 221): 61 of 62 jobs green, the one red being
     * `Deployment overlay (artifact, deploys nothing)`, which is red on every head by design. It is the first run in which BOTH of the
     * splits the docblocks above promised have readings -- run 886 read the SQLite shards while the strict-mode job was still one cell --
     * so it is the run that says whether splitting was the right answer rather than raising a bound again.
     *
     * **The SQLite shards, read a second time.** Four cells, 40.4 to 54.8 minutes against the same `timeout 6600`. Compared with run 886
     * the two heavy cells came down (58.1 to 54.8, 52.6 to 45.5) and the two light ones went up (39.6 to 51.2, 35.5 to 40.4), which is
     * what two readings of the same pair look like and is why `theSlowestEachJobHasBeenMeasuredAt()` keeps the larger of each rather than
     * the newer. The slowest shard on either reading has more than 50 minutes of margin, and no bound was raised to get it.
     *
     * **`Storefront tests, MySQL 8` is now a THIRD reading of the group this bound has twice bitten:** 76m07s in run 723, 86m34s in run
     * 724, 79m06s here. Three readings spanning 14 per cent, every one under the 110 the step allows, so the bound stays where run 724 put
     * it back. The newest figure is NOT the one to carry forward -- run 724's 86.6 is kept, because a run that happened to be quicker
     * retires nothing -- and the answer if a later reading eats the remaining margin is still the split `.github/workflows/ci.yml` names in
     * the job's own comment, not a second raise.
     *
     * **The strict-mode split, read for the first time.** The single cell that reached its inner bound in run 925, and that read 93.5 in
     * run 722 with 16.5 minutes to spare, is two cells here: 75.3 and 34.7. They sum to more than either old reading because each pays its
     * own checkout, install and engine start; what the split bought is 35 minutes of margin on the larger half instead of 16.5, and a
     * failure in one half no longer costs the other half's result.
     *
     * @var array<string, array{job: string, minutes: float}>
     */
    private const MEASURED_IN_RUN_947 = [
        'Storefront tests, MySQL 8' => ['job' => 'tests-mysql', 'minutes' => 79.1],
        // Since 2026-12-23 `Fulfillment, seller API and payment tests`, without the security tests it shared with the group beside it.
        'Fulfillment + security tests, MySQL 8' => ['job' => 'tests-mysql', 'minutes' => 64.8],
        'Marketplace and ledger tests, MySQL 8' => ['job' => 'tests-mysql', 'minutes' => 64.2],
        // Since 2026-12-24 two cells, `(sales channels)` and `(money and catalogue)`: a slow runner stopped the one cell at its bound.
        'Strict-mode tests, MariaDB 11.4.2 (channels, money and catalogue)' => ['job' => 'tests-strict-mode', 'minutes' => 75.3],
        'Strict-mode tests, MariaDB 11.4.2 (fulfillment, costs and the rest)' => ['job' => 'tests-strict-mode', 'minutes' => 34.7],
        'Strict-mode storefront tests, MariaDB 11.4.2' => ['job' => 'tests-strict-mode-storefront', 'minutes' => 50.3],
        'Sales-channel and cost tests, MySQL 8.0 (sales channels N-Z)' => ['job' => 'tests-mysql-sales-channels', 'minutes' => 48.8],
        'Tests, SQLite (PHP 8.3, storefront-security-channels)' => ['job' => 'tests-sqlite', 'minutes' => 54.8],
        'Tests, SQLite (PHP 8.2, the-rest)' => ['job' => 'tests-sqlite', 'minutes' => 51.2],
        'Tests, SQLite (PHP 8.2, storefront-security-channels)' => ['job' => 'tests-sqlite', 'minutes' => 45.5],
        'Tests, SQLite (PHP 8.3, the-rest)' => ['job' => 'tests-sqlite', 'minutes' => 40.4],
    ];

    /**
     * `Storefront tests` is cut in two by one pattern: run 51167876264 stopped it at its bound with a tenth of its tests still to run. The
     * halves cover the directory whatever is added to it, because one selects and the other excludes the SAME pattern.
     */
    public function test_the_two_halves_of_the_storefront_group_are_complements(): void
    {
        $lines = implode("\n", $this->jobBlocks()['tests-mysql']);

        $this->assertSame(1, preg_match('#paths: tests/Unit/Storefront tests/Feature/Storefront [^\n]*--exclude-filter (\S+)$#m', $lines, $excluded));
        $this->assertSame(1, preg_match('#paths: tests/Feature/Storefront --filter (\S+)$#m', $lines, $selected));
        $this->assertSame($excluded[1], $selected[1], 'the two halves cut by two patterns, so a class may fall in both or in neither');
        $this->assertStringContainsString("'Storefront tests', 'Storefront tests (St)'", $lines, 'a half that no matrix entry names is a half that does not run');
    }

    public function test_every_job_declares_a_ceiling(): void
    {
        $missing = [];

        foreach ($this->jobBlocks() as $job => $lines) {
            if ($this->ceilingOf(lines: $lines) === null) {
                $missing[] = $job;
            }
        }

        $this->assertSame(
            [],
            $missing,
            "These jobs declare no timeout-minutes, so GitHub gives them its own default of six hours:\n  " . implode("\n  ", $missing),
        );
    }

    public function test_every_phpunit_step_is_bounded_inside_the_job(): void
    {
        $unbounded = [];
        $jobsWithASuite = 0;

        foreach ($this->jobBlocks() as $job => $lines) {
            foreach ($this->phpunitCommands(lines: $lines) as $command) {
                $jobsWithASuite++;
                if ($this->boundOf(command: $command) === null) {
                    $unbounded[] = $job . ': ' . trim($command);
                }
            }
        }

        $this->assertGreaterThanOrEqual(
            6,
            $jobsWithASuite,
            'fewer phpunit steps were found than the six this workflow runs, so the reader has stopped recognising them',
        );
        $this->assertSame(
            [],
            $unbounded,
            "These phpunit steps are stopped only by their job's ceiling, which cancels the job instead of reporting:\n  " . implode("\n  ", $unbounded),
        );
    }

    public function test_the_bounds_of_a_job_and_its_head_room_fit_inside_its_ceiling(): void
    {
        $tooTight = [];

        foreach ($this->jobBlocks() as $job => $lines) {
            $commands = $this->phpunitCommands(lines: $lines);
            if ($commands === []) {
                continue;
            }

            $ceiling = $this->ceilingOf(lines: $lines);
            $this->assertNotNull($ceiling, $job . ' runs a suite and declares no ceiling');

            $bounded = 0;
            foreach ($commands as $command) {
                $bounded += (int) ceil(((int) $this->boundOf(command: $command)) / 60);
            }

            if ($bounded + self::HEAD_ROOM_MINUTES > $ceiling) {
                $tooTight[] = sprintf(
                    '%s: %d minutes of bounds + %d of head-room > a ceiling of %d',
                    $job,
                    $bounded,
                    self::HEAD_ROOM_MINUTES,
                    $ceiling,
                );
            }
        }

        $this->assertSame(
            [],
            $tooTight,
            "A job whose bounds reach its ceiling can still be cancelled, which is the whole failure:\n  " . implode("\n  ", $tooTight),
        );
    }

    /** A bound is only a report if the step says so: a bare `timeout` leaves exit 124 looking like any other failure. */
    public function test_a_step_that_times_out_says_it_timed_out_and_exits_with_phpunits_own_code(): void
    {
        foreach ($this->jobBlocks() as $job => $lines) {
            if ($this->phpunitCommands(lines: $lines) === []) {
                continue;
            }

            $block = implode("\n", $lines);

            $this->assertStringContainsString('|| status=$?', $block, $job . ' must read the exit code on the line that produces it');
            $this->assertStringContainsString('"$status" -eq 124', $block, $job . ' must recognise a timed-out run');
            $this->assertStringContainsString('::error::TIMEOUT', $block, $job . ' must say in the run that the suite timed out rather than failed');
            $this->assertStringContainsString('exit "$status"', $block, $job . " must exit with phpunit's own code, not the shell's");
        }
    }

    /** The kill-after, so a php process that ignores TERM is still taken down inside the bound rather than left to the ceiling. */
    public function test_every_bound_kills_a_process_that_ignores_the_first_signal(): void
    {
        foreach ($this->jobBlocks() as $job => $lines) {
            foreach ($this->phpunitCommands(lines: $lines) as $command) {
                $this->assertStringContainsString('--kill-after=', $command, $job . ": a bound without --kill-after can be ignored by the process it bounds");
            }
        }
    }

    /**
     * Every record, keeping the SLOWEST reading of each name rather than the newest, so a run that happened to be quick cannot retire
     * the measurement that is nearest the bound. The records are walked one after another rather than merged into a single literal: a
     * name that appears in two of them would keep only the later reading if they were spread together, which is the one thing this
     * method exists to prevent.
     *
     * @return array<string, array{job: string, minutes: float}>
     */
    private function theSlowestEachJobHasBeenMeasuredAt(): array
    {
        $slowest = self::MEASURED_IN_RUN_682;

        foreach ([self::MEASURED_IN_RUN_722, self::MEASURED_IN_RUN_724, self::MEASURED_IN_RUN_886, self::MEASURED_IN_RUN_947] as $record) {
            foreach ($record as $name => $measurement) {
                if (!isset($slowest[$name]) || $measurement['minutes'] > $slowest[$name]['minutes']) {
                    $slowest[$name] = $measurement;
                }
            }
        }

        return $slowest;
    }

    public function test_no_measured_wall_time_is_above_the_bound_of_the_job_that_produced_it(): void
    {
        $blocks = $this->jobBlocks();
        $over = [];

        foreach ($this->theSlowestEachJobHasBeenMeasuredAt() as $name => $measurement) {
            $this->assertArrayHasKey(
                $measurement['job'],
                $blocks,
                $name . ' is recorded against the job ' . $measurement['job'] . ', which the workflow no longer has: re-measure it',
            );

            $bounds = array_map(
                fn (string $command): int => (int) $this->boundOf(command: $command),
                $this->phpunitCommands(lines: $blocks[$measurement['job']]),
            );
            $this->assertNotEmpty($bounds, $measurement['job'] . ' runs no bounded suite, so this measurement describes nothing');

            $minutes = max($bounds) / 60;
            if ($measurement['minutes'] > $minutes) {
                $over[] = sprintf('%s took %.1f minutes and its bound is %.0f', $name, $measurement['minutes'], $minutes);
            }
        }

        $this->assertSame(
            [],
            $over,
            "A measured run is already past its own bound, so the next one is a timed-out job:\n  " . implode("\n  ", $over),
        );
    }

    /** @return array<string, list<string>> the lines of each job, by name, split at the two-space keys under `jobs:` */
    private function jobBlocks(): array
    {
        $lines = file($this->repositoryRoot() . '/' . self::WORKFLOW, FILE_IGNORE_NEW_LINES);
        $this->assertIsArray($lines, 'the CI workflow could not be read');

        $blocks = [];
        $current = null;
        $inJobs = false;
        foreach ($lines as $line) {
            if (preg_match('/^jobs:\s*$/', $line) === 1) {
                $inJobs = true;
                continue;
            }
            if (!$inJobs) {
                continue;
            }
            if (preg_match('/^  ([A-Za-z0-9_-]+):\s*$/', $line, $match) === 1) {
                $current = $match[1];
                $blocks[$current] = [];
            }
            if ($current !== null) {
                $blocks[$current][] = $line;
            }
        }

        $this->assertNotEmpty($blocks, 'no jobs were read out of the workflow');

        return $blocks;
    }

    /**
     * The command lines of a job that run phpunit, comments left out -- a commented-out example would otherwise read as a step.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function phpunitCommands(array $lines): array
    {
        $commands = [];
        foreach ($lines as $line) {
            if (str_starts_with(ltrim($line), '#') || !str_contains($line, 'vendor/bin/phpunit')) {
                continue;
            }
            $commands[] = $line;
        }

        return $commands;
    }

    /** The seconds a `timeout` before phpunit allows it, or null when the command is bounded by nothing but the job's ceiling. */
    private function boundOf(string $command): ?int
    {
        $before = substr($command, 0, (int) strpos($command, 'vendor/bin/phpunit'));

        if (preg_match('/\btimeout\s+(?:-[^\s]+\s+)*(\d+)\s/', $before, $match) !== 1) {
            return null;
        }

        return (int) $match[1];
    }

    /** @param  list<string>  $lines */
    private function ceilingOf(array $lines): ?int
    {
        foreach ($lines as $line) {
            if (preg_match('/^    timeout-minutes:\s*(\d+)\s*$/', $line, $match) === 1) {
                return (int) $match[1];
            }
        }

        return null;
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }
}
