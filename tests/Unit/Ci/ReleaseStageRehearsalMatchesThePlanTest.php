<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The release rehearsal and the release plan say the same thing about the six stage packages (`axis-m`:288).
 *
 * `docs/gcc/tools/rehearse_release_stages.sh` builds the six packages of `SECURITY_RELEASE_PLAN.md`, applies each one to a scratch
 * copy of the baseline, verifies it and takes all six back. It asserts the plan's own numbers as it goes, which is only worth
 * anything while those numbers are the plan's: a rehearsal carrying its own private table would pass forever and prove nothing.
 *
 * So this reads both tables and holds them together -- how many files each package holds, how many language files it merges, how
 * many migrations it carries, how many files move by hand, and which commit is the tip of each stage.
 *
 * The rehearsal itself is NOT a CI job, deliberately: every input is a frozen commit and every tool it runs is the copy the release
 * carries, so the answer cannot change between two pushes, and re-running it on each one would spend twenty minutes re-proving
 * yesterday's fact. What can change is this repository's copy of the numbers, and that is what this test watches. The rehearsal is
 * run deliberately -- before the deployment, and whenever a stage tip moves.
 */
class ReleaseStageRehearsalMatchesThePlanTest extends TestCase
{
    private const TOOL = 'docs/gcc/tools/rehearse_release_stages.sh';

    private const PLAN = 'docs/gcc/SECURITY_RELEASE_PLAN.md';

    /** Commands that would reach a server, a database or the network: a rehearsal runs on a copy, offline. */
    private const REACHES_BEYOND_THE_COPY = '/\b(curl|wget|ssh|scp|rsync|mysql|mysqldump|gh|aws|docker)\b/';

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 3);
    }

    public function test_every_stage_the_rehearsal_builds_carries_what_the_plan_says_it_carries(): void
    {
        $plan = $this->planTable();
        $rehearsal = $this->rehearsalTable();

        $this->assertSame([1, 2, 3, 4, 5], array_keys($plan), "the plan's table names stages 1 to 5");
        $this->assertSame([0, 1, 2, 3, 4, 5], array_keys($rehearsal), 'the rehearsal runs stage 0 as well, which the plan describes in its own paragraph');

        foreach ($plan as $stage => $expected) {
            $this->assertSame(
                $expected,
                ['files' => $rehearsal[$stage]['files'], 'languages' => $rehearsal[$stage]['languages'], 'migrations' => $rehearsal[$stage]['migrations'], 'by_hand' => $rehearsal[$stage]['by_hand']],
                "stage {$stage}: the rehearsal asserts numbers the plan does not state",
            );
        }
    }

    public function test_the_states_the_rehearsal_expects_from_verify_add_up_to_the_files_the_package_holds(): void
    {
        foreach ($this->rehearsalTable() as $stage => $row) {
            $this->assertSame(
                $row['files'],
                array_sum($row['states']),
                "stage {$stage}: verify is expected to report on " . array_sum($row['states']) . " file(s), and the package holds {$row['files']}",
            );
            $this->assertSame(
                $row['languages'],
                $row['states']['MERGE'] ?? 0,
                "stage {$stage}: a language file is the one kind of file verify reports as MERGE, so the two counts are the same number",
            );
        }
    }

    public function test_the_tip_of_every_stage_is_the_commit_the_plan_names(): void
    {
        $plan = (string) file_get_contents($this->root . '/' . self::PLAN);
        preg_match_all('/\*\*tip `([0-9a-f]{40})`\*\*/', $plan, $tips);
        $this->assertCount(5, $tips[1], "the plan prints the tip of each of its five stages");

        $rehearsal = $this->rehearsalTable();
        foreach ($tips[1] as $index => $tip) {
            $this->assertSame($tip, $rehearsal[$index + 1]['tip'], 'stage ' . ($index + 1) . ": the rehearsal builds a different tip from the one the plan names");
        }

        $this->assertSame(1, preg_match('/^S0=([0-9a-f]{40})\b/m', $plan, $hotfix), "the plan's recipe sets S0 to stage 0's commit");
        $this->assertSame($hotfix[1], $rehearsal[0]['tip'], "stage 0: the rehearsal builds a different commit from the plan's S0");

        $this->assertSame(1, preg_match('/^BASELINE=([0-9a-f]{40})\b/m', $plan, $baseline), "the plan's recipe sets BASELINE to the tree the server runs");
        $this->assertStringContainsString("BASELINE={$baseline[1]}", $this->tool(), 'the rehearsal starts from a different baseline than the plan');
    }

    public function test_the_rehearsal_runs_on_a_copy_and_reaches_no_server_no_database_and_no_network(): void
    {
        $lines = explode("\n", $this->tool());
        $reaching = array_filter($lines, static fn (string $line): bool => !str_starts_with(ltrim($line), '#')
            && preg_match(self::REACHES_BEYOND_THE_COPY, $line) === 1);

        $this->assertSame([], array_values($reaching), 'these lines would reach beyond the copy the rehearsal is allowed to touch');
        $this->assertStringNotContainsString('sudo', $this->tool());
    }

    public function test_the_plan_names_the_rehearsal_so_that_a_reader_of_the_plan_finds_it(): void
    {
        $this->assertStringContainsString(
            self::TOOL,
            (string) file_get_contents($this->root . '/' . self::PLAN),
            'the plan describes the recipe by hand and never says that a tool runs it',
        );
    }

    public function test_the_all_at_once_package_the_rehearsal_builds_is_the_one_the_plan_states(): void
    {
        $plan = (string) file_get_contents($this->root . '/' . self::PLAN);
        $this->assertSame(
            1,
            preg_match('/`(\d+) files, base ([0-9a-f]{40}), head ([0-9a-f]{40}), migrations (\d+)`/', $plan, $expected),
            "the plan states what the all-at-once package holds",
        );

        $tool = $this->tool();
        foreach (['ALL_AT_ONCE=' . $expected[3], 'ALL_AT_ONCE_FILES=' . $expected[1], 'ALL_AT_ONCE_MIGRATIONS=' . $expected[4]] as $line) {
            $this->assertStringContainsString($line, $tool, "the rehearsal does not build the all-at-once package the plan states ({$line})");
        }
        $this->assertStringContainsString('BASELINE=' . $expected[2], $tool, 'the all-at-once package is built from a different baseline than the plan states');

        $this->assertSame(1, preg_match('/^ALL_AT_ONCE_VERIFY="([A-Z= \d]+)"$/m', $tool, $states), 'the rehearsal states what verify reports for that package');
        $this->assertSame(
            (int) $expected[1],
            array_sum(array_map(static fn (string $state): int => (int) explode('=', $state)[1], explode(' ', $states[1]))),
            'the states the rehearsal expects do not add up to the files the all-at-once package holds',
        );
        $readable = implode(', ', array_map(static function (string $state): string {
            [$name, $count] = explode('=', $state);

            return "{$count} {$name}";
        }, explode(' ', $states[1])));
        $this->assertStringContainsString($readable, $plan, 'the plan does not record the states the rehearsal expects from that package');
    }

    public function test_the_workflow_runs_the_rehearsal_only_when_a_dispatch_asks_for_it(): void
    {
        $workflow = (string) file_get_contents($this->root . '/.github/workflows/ci.yml');

        $this->assertStringContainsString('release-stage-rehearsal:', $workflow, 'the workflow has no job that runs the rehearsal');
        $this->assertStringContainsString('bash ' . self::TOOL, $workflow, 'the job does not run the rehearsal tool');
        $this->assertStringContainsString('if: inputs.rehearse_release_stages', $workflow, 'the job is not gated on the dispatch input, so it would run on every push');
        $this->assertStringContainsString('rehearse_release_stages:', $workflow, 'the dispatch input the job is gated on is not declared, so the job could never run');
        $this->assertStringContainsString("git fetch --quiet origin 'refs/heads/gcc/release/*", $workflow, 'the job does not fetch the release branches the packages are built from');
    }

    /**
     * The one clause of the rollback criterion (`axis-m`:287) that no apply can prove. A rollback puts files back; what the document
     * has to carry is what it CANNOT put back, and where that step goes in the window. The rehearsal walks the six packages
     * backwards and the deployer's own tests prove the by-hand files come back from their saved copies -- this holds the rest: that
     * section 5 still names the irreversible steps, and that the order it prescribes takes the backups first and leaves those steps
     * last. Without it the paragraph could be lost while every test stayed green, and the runbook would read as if a rollback undid
     * everything.
     */
    public function test_the_plan_names_what_a_rollback_cannot_undo_and_keeps_it_last_in_the_window(): void
    {
        $plan = (string) file_get_contents($this->root . '/' . self::PLAN);

        $this->assertSame(
            1,
            preg_match('/### What cannot be undone.*?(?=\n## )/s', $plan, $section),
            'the rollback section no longer says what cannot be undone',
        );

        foreach (['2026_11_26_100000', '100100', '100200', '--remove-public'] as $irreversible) {
            $this->assertStringContainsString($irreversible, $section[0], "the plan does not name {$irreversible} among the steps a rollback cannot undo");
        }

        $this->assertSame(
            1,
            preg_match('/\*\*The safe reversible order.*/s', $section[0], $order),
            'the plan no longer prescribes an order that keeps the irreversible steps last',
        );

        $backupsFirst = strpos($order[0], 'take the backups');
        $thenTheFiles = strpos($order[0], 'deploy the files');
        $andOnlyThenWhatCannotBeUndone = strpos($order[0], 'not reversible');

        $this->assertNotFalse($backupsFirst, 'the order does not start with the backups');
        $this->assertNotFalse($thenTheFiles, 'the order does not deploy the files before anything irreversible');
        $this->assertNotFalse($andOnlyThenWhatCannotBeUndone, 'the order does not mark the step that cannot be reversed');
        $this->assertTrue(
            $backupsFirst < $thenTheFiles && $thenTheFiles < $andOnlyThenWhatCannotBeUndone,
            'the order the plan prescribes no longer takes the backups first and leaves what cannot be undone last',
        );
    }

    /**
     * The plan's own table: `| 1 | 50 | 7 / 43 | 7 | **3** | 0 |` -- stage, files, added / modified, language files merged,
     * migrations, files by hand.
     *
     * @return array<int, array{files: int, languages: int, migrations: int, by_hand: int}>
     */
    private function planTable(): array
    {
        $plan = (string) file_get_contents($this->root . '/' . self::PLAN);
        preg_match_all('/^\| (\d) \| (\d+) \| \d+ \/ \d+ \| (\d+) \| \*{0,2}(\d+)\*{0,2} \| (\d+) \|$/m', $plan, $rows, PREG_SET_ORDER);
        $this->assertNotEmpty($rows, "the plan's package table was not found, so nothing would be compared");

        $table = [];
        foreach ($rows as $row) {
            $table[(int) $row[1]] = ['files' => (int) $row[2], 'languages' => (int) $row[3], 'migrations' => (int) $row[4], 'by_hand' => (int) $row[5]];
        }
        ksort($table);

        return $table;
    }

    /**
     * The rehearsal's own table: `"2:b7842fa1…:97:4:0:CLEAN=87 MERGE=7 NEW=3"`.
     *
     * @return array<int, array{tip: string, files: int, by_hand: int, migrations: int, languages: int, states: array<string, int>}>
     */
    private function rehearsalTable(): array
    {
        preg_match('/^STAGES=\((.*?)^\)$/ms', $this->tool(), $block);
        $this->assertNotEmpty($block, "the rehearsal's STAGES table was not found, so nothing would be compared");

        preg_match_all('/^\s*"(\d):([^:]+):(\d+):(\d+):(\d+):([A-Z= \d]+)"$/m', $block[1], $rows, PREG_SET_ORDER);
        $this->assertCount(6, $rows, 'the rehearsal names six stages');

        $hotfix = null;
        $this->assertSame(1, preg_match('/^S0=([0-9a-f]{40})\b/m', $this->tool(), $found), 'the rehearsal sets S0');
        $hotfix = $found[1];

        $table = [];
        foreach ($rows as $row) {
            $states = [];
            foreach (explode(' ', $row[6]) as $state) {
                [$name, $count] = explode('=', $state);
                $states[$name] = (int) $count;
            }
            $table[(int) $row[1]] = [
                'tip' => $row[2] === '$S0' ? $hotfix : $row[2],
                'files' => (int) $row[3],
                'by_hand' => (int) $row[4],
                'migrations' => (int) $row[5],
                'languages' => $states['MERGE'] ?? 0,
                'states' => $states,
            ];
        }
        ksort($table);

        return $table;
    }

    private function tool(): string
    {
        $path = $this->root . '/' . self::TOOL;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
