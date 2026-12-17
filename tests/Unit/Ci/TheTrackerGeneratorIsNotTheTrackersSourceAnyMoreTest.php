<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * `docs/gcc/tools/tracker-generator/` wrote the tracker once, and has not been its source since 2026-11-23.
 *
 * Its README said it reproduced the published files. It does not: run against `docs/gcc/`, `gen_main.py` writes the state of
 * 2026-11-23 over whatever is there, without an error and without a word. On 2026-12-17 one session read that sentence, ran it, and
 * rolled 16 published files back four weeks -- 1,775 criteria became 1,753, MET 1,588 became 867 -- because every criterion raised
 * since its last run was raised by editing `tracker/*.md` by hand, and none of those 235 corrections is in `data/` or `gen_main.py`.
 * Nothing was lost, because the tree was clean and `git show HEAD:<path> > <path>` put all 16 back.
 *
 * The README now carries the measurement and the warning. A warning is only worth the page it is on if the page stays true, so this
 * holds three things about it:
 *
 *  - **Its published-tracker column is the published tracker.** Recounted here off the axis files. A figures table that drifts is how
 *    the reader of a warning decides the warning is out of date and runs the thing anyway.
 *  - **The warning comes before the instructions.** A reader who copies the first command they meet must meet the warning first.
 *  - **No copyable command writes into the repository.** Every `gen_main.py` / `gen_pr_ledger.py` line inside a fenced block passes an
 *    absolute path, so the command a reader copies writes to a scratch directory. The prose may quote `../..` -- it has to, to say what
 *    was run -- but a fence is what gets copied.
 *
 * The right-hand column of that table (what the generator writes) is a recorded measurement, not re-measured here: re-measuring it
 * means running the generator, which is the one thing this page exists to stop.
 */
class TheTrackerGeneratorIsNotTheTrackersSourceAnyMoreTest extends TestCase
{
    private const README = 'docs/gcc/tools/tracker-generator/README.md';

    private const WARNING = '## DO NOT RUN THIS AGAINST THE PUBLISHED FILES';

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    public function test_the_published_column_of_the_table_is_the_published_tracker_recounted(): void
    {
        $counted = $this->criterionCounts();

        $expected = [
            'requirements' => $this->requirementCount(),
            'acceptance criteria' => array_sum($counted),
            'MET' => $counted['MET'],
            'CODED' => $counted['CODED'],
        ];

        foreach ($expected as $label => $figure) {
            $this->assertMatchesRegularExpression(
                '/^\| ' . preg_quote($label, '/') . ' \| ' . preg_quote(number_format($figure), '/') . ' \|/m',
                $this->readme(),
                "the warning page states a different number of $label than the published tracker holds (" . number_format($figure)
                . '). Its figures are what persuade a reader the warning is current, so they have to be the real ones. Recount with '
                . 'the snippet in TheFinalCompletionDashboardIsWhatItsToolProducesTest and correct the table in ' . self::README,
            );
        }
    }

    public function test_the_warning_comes_before_the_instructions_for_running_it(): void
    {
        $readme = $this->readme();
        $warning = strpos($readme, self::WARNING);
        $run = strpos($readme, '## Run it');

        $this->assertIsInt($warning, self::README . ' no longer carries the warning that the generator overwrites the published files');
        $this->assertIsInt($run, self::README . ' no longer has a "Run it" section, so this guard is reading the wrong page');
        $this->assertLessThan(
            $run,
            $warning,
            'the instructions for running the generator come before the warning that it rolls the tracker back four weeks',
        );
    }

    public function test_no_command_a_reader_can_copy_writes_over_the_published_tracker(): void
    {
        foreach ($this->fencedLines() as $line) {
            if (preg_match('/(gen_main|gen_pr_ledger)\.py\s+(\S+)/', $line, $found) !== 1) {
                continue;
            }

            $this->assertStringStartsWith(
                '/',
                $found[2],
                'a command a reader can copy runs ' . $found[1] . '.py against a relative path, which is how the published tracker was '
                . "overwritten on 2026-12-17. Give it an absolute scratch directory:\n  " . trim($line),
            );
        }
    }

    /** @return list<string> */
    private function fencedLines(): array
    {
        $inside = false;
        $lines = [];

        foreach (explode("\n", $this->readme()) as $line) {
            if (str_starts_with($line, '```')) {
                $inside = !$inside;
                continue;
            }
            if ($inside) {
                $lines[] = $line;
            }
        }

        $this->assertFalse($inside, self::README . ' has an unclosed code fence, so this guard cannot tell prose from a command');
        $this->assertNotEmpty($lines, self::README . ' holds no commands at all, so this guard is reading the wrong page');

        return $lines;
    }

    private function readme(): string
    {
        $path = $this->repositoryRoot() . '/' . self::README;

        $this->assertFileExists($path, 'the page that warns a session off running the generator is not in the repository');

        return (string) file_get_contents($path);
    }

    /** @return array{MET:int, CODED:int, MISSING:int, BLOCKED:int} */
    private function criterionCounts(): array
    {
        $counts = ['MET' => 0, 'CODED' => 0, 'MISSING' => 0, 'BLOCKED' => 0];

        foreach ($this->axisFiles() as $file) {
            foreach (file($file) ?: [] as $line) {
                if (preg_match('/^  - \[(MET|CODED|MISSING|BLOCKED)\]/', $line, $found) === 1) {
                    $counts[$found[1]]++;
                }
            }
        }

        return $counts;
    }

    private function requirementCount(): int
    {
        $requirements = 0;

        foreach ($this->axisFiles() as $file) {
            foreach (file($file) ?: [] as $line) {
                if (str_starts_with($line, '#### ')) {
                    $requirements++;
                }
            }
        }

        return $requirements;
    }

    /** @return list<string> */
    private function axisFiles(): array
    {
        $files = glob($this->repositoryRoot() . '/docs/gcc/tracker/axis-*.md') ?: [];

        $this->assertCount(13, $files, 'the tracker does not hold thirteen axis files, so a recount here would not be of the whole plan');

        return $files;
    }
}
