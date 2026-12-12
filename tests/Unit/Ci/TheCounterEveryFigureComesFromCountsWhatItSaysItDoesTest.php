<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The script every published figure of this programme comes from, counted against a tracker whose numbers are countable by eye.
 *
 * `count.php` produces the MET / CODED / MISSING totals, the per-axis table, the launch-ready figure and the evidence classification.
 * `ExecutiveAssessmentIsCurrentTest` has eight cases and every one of them compares the DOCUMENT against what this script prints, which
 * leaves the script itself unchecked: a counter that stopped recognising a tag, counted a criterion twice, or skipped an axis file would
 * move every published figure together and all eight would stay green. The owner's own standing rule names the matching risk from the
 * other side -- MET numbers must not rise by reclassification -- and a counter nobody checks is how they could rise by accident.
 *
 * So `tests/Fixtures/counter/` holds two small axis files, one requirement per shape, and this asserts the figures they must produce. Each
 * is small enough to count by hand from the fixture, which is the point: the fixture is the independent reading.
 *
 * The shapes, one per requirement: a block with no criteria (not a requirement at all), proven and launch-ready, coded and waiting on a
 * reviewer, partial and waiting on a decision, not started, and the edges of the evidence classification -- a dead-head run and a draft
 * pull request, a line that names both a draft and a commit (the commit wins, because it can still be checked out), and English that
 * looks like a commit (`effacade` is eight hex letters and no digit, so the pattern must not take it for one).
 */
class TheCounterEveryFigureComesFromCountsWhatItSaysItDoesTest extends TestCase
{
    private const COUNTER = 'docs/gcc/audits/2026-11-24-post-merge-assessment/count.php';

    private const FIXTURE = 'tests/Fixtures/counter';

    /** ax, reqs, crit, met, coded, missing, dev, proven, provenR, codedR, partial, notStart, decision, review, launch. */
    private const ROWS = [
        ['A', 4, 8, 4, 1, 3, '63%', '50%', 1, 1, 1, 1, 1, 1, 1],
        ['B', 1, 4, 2, 1, 1, '75%', '50%', 0, 0, 1, 0, 0, 0, 0],
        ['ALL', 5, 12, 6, 2, 4, '67%', '50%', 1, 1, 2, 1, 1, 1, 1],
    ];

    public function test_every_row_of_the_table_is_what_the_fixture_says_it_must_be(): void
    {
        $printed = $this->counted();

        foreach (self::ROWS as $row) {
            $this->assertSame(
                $row,
                $this->rowOf((string) $row[0], $printed),
                'the counter read the fixture tracker and printed a different row for ' . $row[0] . ":\n" . $printed,
            );
        }
    }

    public function test_the_evidence_classification_puts_each_form_where_it_belongs(): void
    {
        $printed = $this->counted();

        $this->assertStringContainsString(
            'evidence of a met or coded criterion: 5 read after the merge, 2 on a draft head, 1 naming neither',
            $printed,
            "the three evidence forms are not classified as the fixture says:\n" . $printed,
        );
        $this->assertStringContainsString(
            'distinct test files cited by a met or coded criterion: 3',
            $printed,
            "the fixture cites one .php path in A, and a .php and a .dart path in B:\n" . $printed,
        );
    }

    public function test_the_three_states_still_sum_to_the_criteria_it_counted(): void
    {
        $this->assertStringContainsString(
            'in code: 8 of 12 (67%) | proven: 6 of 12 (50%) | the three states sum to 12',
            $this->counted(),
            'the summary line disagrees with the table it is printed under',
        );
    }

    /** And the real tracker is still counted when no directory is named, which is how every other caller uses it. */
    public function test_it_counts_the_real_tracker_when_no_directory_is_named(): void
    {
        $printed = $this->counted(fixture: false);

        $this->assertMatchesRegularExpression('/^ALL\s+\d+\s+1[6-9]\d\d\s/m', $printed, "the ALL row is not the real tracker's:\n" . $printed);
        $this->assertMatchesRegularExpression('/the three states sum to 1[6-9]\d\d$/m', $printed, 'the real total is no longer in the 1,600s or 1,700s');
    }

    public function test_it_refuses_a_directory_that_holds_no_axis_file(): void
    {
        $empty = sys_get_temp_dir() . '/counter-nothing-' . getmypid();
        @mkdir($empty);

        try {
            exec($this->command('--tracker=' . $empty), $output, $status);

            $this->assertSame(2, $status, 'the counter printed a table for a directory with no tracker in it');
            $this->assertStringContainsString('holds no axis-*.md file', implode("\n", $output));
        } finally {
            @rmdir($empty);
        }
    }

    /** @return list<mixed> the row as the table prints it, numbers as integers and the two percentages as they are written */
    private function rowOf(string $axis, string $printed): array
    {
        foreach (preg_split('/\r?\n/', $printed) ?: [] as $line) {
            $cells = preg_split('/\s+/', trim($line)) ?: [];

            if (($cells[0] ?? '') !== $axis || count($cells) !== 15) {
                continue;
            }

            $row = [];

            foreach ($cells as $at => $cell) {
                // The axis letter and the two percentages are read as they are written; everything else is a count.
                $row[] = in_array($at, [0, 6, 7], true) ? $cell : (int) $cell;
            }

            return $row;
        }

        $this->fail('the counter printed no row for ' . $axis . ":\n" . $printed);
    }

    private function counted(bool $fixture = true): string
    {
        exec($this->command($fixture ? '--tracker=' . self::FIXTURE : ''), $output, $status);

        $printed = implode("\n", $output);

        $this->assertSame(0, $status, "the counter exited {$status}:\n" . $printed);

        return $printed;
    }

    private function command(string $argument): string
    {
        return 'cd ' . escapeshellarg(dirname(__DIR__, 3)) . ' && ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::COUNTER)
            . ($argument === '' ? '' : ' ' . escapeshellarg($argument)) . ' 2>&1';
    }
}
