<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\WalksTheDocsHub;

/**
 * M3-01: the executive assessment describes the project as it is TODAY, not only as it was on an audit date.
 *
 * Discovery-01 report 01 is the audit-date assessment and stays as it is. What made its successor necessary is that its premises went out
 * of date -- it says no pull request exists in the three repositories and that any application change is No-Go -- and what makes a living
 * assessment worth writing is that the same cannot happen to it quietly.
 *
 * So the figures in `EXECUTIVE_ASSESSMENT.md` are not read as prose: this runs `count.php`, the one script every figure of this programme
 * comes from, and checks the assessment against what it prints NOW. A criterion moved in any axis file changes that output, and the
 * assessment then fails here until somebody updates it. That is the difference between a document that is current and one that was.
 *
 * The three tags are checked too, because report 01's own rule was that every conclusion carries VERIFIED, INFERRED or UNKNOWN, and an
 * assessment that drops the tags is a worse document than the one it replaces.
 */
class ExecutiveAssessmentIsCurrentTest extends TestCase
{
    private const ASSESSMENT = 'EXECUTIVE_ASSESSMENT.md';

    private const COUNTER = 'audits/2026-11-24-post-merge-assessment/count.php';

    private const REFRESHER = 'tools/refresh_executive_assessment.php';

    /** The thirteen axes the tracker holds, and the total row. */
    private const AXES = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M'];

    /** The tags report 01 used, which this one keeps. */
    private const TAGS = ['VERIFIED', 'INFERRED', 'UNKNOWN'];

    use WalksTheDocsHub;

    public function test_every_axis_row_is_the_row_the_counter_prints_now(): void
    {
        $counted = $this->countedRows();
        $stated = $this->statedRows();

        $this->assertSame(
            array_keys($counted),
            array_keys($stated),
            'the assessment does not carry a row for every axis the counter prints',
        );

        foreach ($counted as $axis => $figures) {
            $this->assertSame(
                $figures,
                $stated[$axis],
                "Axis {$axis}'s row in EXECUTIVE_ASSESSMENT.md is not what the counter prints now. THIS IS THE GUARD DOING ITS JOB, not a "
                . 'broken test: a criterion moved in an axis file, so the assessment is out of date. The fix is ONE COMMAND -- run '
                . '`php docs/gcc/tools/refresh_executive_assessment.php`, which rewrites every figure from the counter and touches '
                . 'nothing else. Do not relax this test instead.',
            );
        }
    }

    public function test_the_headline_figures_are_the_counters_own(): void
    {
        $all = $this->countedRows()['All'];
        $text = $this->contentsOf(document: self::ASSESSMENT);

        [$criteria, $met, $coded, $missing] = [$all['criteria'], $all['met'], $all['coded'], $all['missing']];

        $this->assertSame($criteria, $met + $coded + $missing, 'the three states no longer sum to the criteria, so one of them is misread');

        foreach ([$met, $coded, $missing, $all['requirements']] as $figure) {
            $this->assertStringContainsString(
                number_format($figure),
                $text,
                "The assessment does not carry the figure {$figure} the counter prints. Run "
                . '`php docs/gcc/tools/refresh_executive_assessment.php`.',
            );
        }

        $this->assertStringContainsString(
            number_format($met) . ' of ' . number_format($criteria),
            $text,
            'the proven figure is not stated as a share of the criteria',
        );
    }

    public function test_every_statement_carries_one_of_the_three_tags(): void
    {
        $untagged = [];

        foreach ($this->statements() as $number => $paragraph) {
            $tagged = false;

            foreach (self::TAGS as $tag) {
                $tagged = $tagged || str_contains($paragraph, $tag);
            }

            if (!$tagged) {
                $untagged[] = $number . ': ' . mb_substr($paragraph, 0, 90);
            }
        }

        $this->assertSame([], $untagged, "A conclusion with no tag is the thing report 01's own rule forbids:\n  " . implode("\n  ", $untagged));
    }

    /**
     * The refresher is what makes the strictness above reasonable: a failing figure is one command away from fixed, not an editing job.
     * `--check` is the same question this class asks, asked by the tool that answers it, so the two cannot disagree.
     */
    public function test_the_refresh_tool_says_the_document_is_current(): void
    {
        $tool = $this->repositoryRoot() . '/' . self::DOCS . '/' . self::REFRESHER;
        $this->assertFileExists($tool, 'the one-command fix named in the document and in these failures has gone');

        $output = [];
        $status = 1;
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tool) . ' --check 2>&1', $output, $status);

        $this->assertSame(
            0,
            $status,
            "The assessment is out of date. Run `php docs/gcc/tools/refresh_executive_assessment.php`:\n" . implode("\n", $output),
        );
    }

    public function test_it_names_the_counter_it_is_built_from_and_that_script_is_there(): void
    {
        $this->assertFileExists($this->repositoryRoot() . '/' . self::DOCS . '/' . self::COUNTER, 'the counter every figure comes from has moved');
        $this->assertStringContainsString('count.php', $this->contentsOf(document: self::ASSESSMENT), 'the assessment must name the script its figures come from');
        $this->assertStringContainsString(
            'refresh_executive_assessment.php',
            $this->contentsOf(document: self::ASSESSMENT),
            'the assessment must name the one command that refreshes it, or the next reader to hit this guard has an editing job instead',
        );
    }

    public function test_every_document_it_points_at_is_there(): void
    {
        $missing = [];

        foreach ($this->documentsNamedIn(text: $this->contentsOf(document: self::ASSESSMENT)) as $named) {
            if (!is_file($this->repositoryRoot() . '/' . self::DOCS . '/' . $named) && !is_file($this->repositoryRoot() . '/' . $named)) {
                $missing[] = $named;
            }
        }

        $this->assertSame([], $missing, 'the assessment points at documents that are not there: ' . implode(', ', $missing));
    }

    public function test_it_is_reached_by_following_links_from_the_hub(): void
    {
        $reached = $this->documentsReachableFromTheHub();

        $this->assertArrayHasKey(self::ASSESSMENT, $reached, 'nothing a reader opens leads to the assessment');
        $this->assertArrayNotHasKey('NO_DOCUMENT_LINKS_THIS.md', $reached, 'the walk reaches names that are in no link at all');
    }

    public function test_it_says_what_it_does_not_know(): void
    {
        $text = $this->contentsOf(document: self::ASSESSMENT);

        $this->assertStringContainsString('COVERAGE_GAPS.md', $text, 'an assessment has to point at the register of what was not inspected');
        $this->assertStringContainsString(
            'G0 is open',
            $text,
            'the assessment must say the gate is open: a summary that reads as a clearance is the failure this requirement is about',
        );
    }

    /**
     * What `count.php` prints now, by axis and for the total.
     *
     * @return array<string, array{requirements: int, criteria: int, met: int, coded: int, missing: int}>
     */
    private function countedRows(): array
    {
        $script = $this->repositoryRoot() . '/' . self::DOCS . '/' . self::COUNTER;
        $output = [];
        $status = 1;

        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $output, $status);

        $this->assertSame(0, $status, "count.php did not run, so nothing here could be checked:\n" . implode("\n", $output));

        $rows = [];

        foreach ($output as $line) {
            if (preg_match('/^(' . implode('|', self::AXES) . '|ALL)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s/', $line, $match) !== 1) {
                continue;
            }

            $rows[$match[1] === 'ALL' ? 'All' : $match[1]] = [
                'requirements' => (int) $match[2],
                'criteria' => (int) $match[3],
                'met' => (int) $match[4],
                'coded' => (int) $match[5],
                'missing' => (int) $match[6],
            ];
        }

        $this->assertSame([...self::AXES, 'All'], array_keys($rows), 'count.php no longer prints a row for every axis and a total');

        return $rows;
    }

    /**
     * The figures the assessment's table states, by axis.
     *
     * @return array<string, array{requirements: int, criteria: int, met: int, coded: int, missing: int}>
     */
    private function statedRows(): array
    {
        $rows = [];

        foreach (explode("\n", $this->contentsOf(document: self::ASSESSMENT)) as $line) {
            $cells = array_map('trim', explode('|', trim($line, "| \t")));

            if (count($cells) !== 8) {
                continue;
            }

            $axis = $this->axisOf($cells[0]);
            $figures = array_map(static fn (string $cell): string => str_replace([',', '*'], '', $cell), array_slice($cells, 1, 5));

            if ($axis === null || array_filter($figures, static fn (string $cell): bool => !ctype_digit($cell)) !== []) {
                continue;
            }

            $rows[$axis] = array_combine(['requirements', 'criteria', 'met', 'coded', 'missing'], array_map('intval', $figures));
        }

        return $rows;
    }

    /** The axis a table cell names: a single letter, or the total row's own word. */
    private function axisOf(string $cell): ?string
    {
        $name = trim(str_replace('**', '', $cell));

        if (preg_match('/^(' . implode('|', self::AXES) . ')(\s|$|—|-)/u', $name, $match) === 1) {
            return $match[1];
        }

        return $name === 'All' ? 'All' : null;
    }

    /**
     * Everything the assessment states, one entry each: a bullet, a numbered item, or a paragraph of prose under a numbered section.
     * A heading, a table row, a rule and the introduction are not conclusions.
     *
     * A BULLET IS ITS OWN STATEMENT, and that is the whole point of reading it this way: an earlier version of this test split the file on
     * blank lines, so a list of six tagged bullets and one untagged one passed -- the block held a tag. Dropping the tag from one bullet
     * now fails here, which is what was wanted.
     *
     * @return array<string, string>
     */
    private function statements(): array
    {
        $statements = [];
        $inSections = false;
        $paragraph = '';
        $at = 0;

        foreach (explode("\n", $this->contentsOf(document: self::ASSESSMENT)) as $index => $line) {
            $line = rtrim($line);
            $number = $index + 1;
            $isBullet = preg_match('/^(-|\d+\.)\s/', $line) === 1;

            if (str_starts_with($line, '## ')) {
                $inSections = true;
                $paragraph = '';

                continue;
            }

            if (!$inSections || str_starts_with($line, '#') || str_starts_with($line, '|') || str_starts_with($line, '---') || str_starts_with($line, '<!--')) {
                $paragraph = '';

                continue;
            }

            if ($line === '') {
                $paragraph = '';

                continue;
            }

            if ($isBullet || $paragraph === '') {
                $at = $number;
                $statements[(string) $at] = $line;
                $paragraph = $line;

                continue;
            }

            $statements[(string) $at] .= ' ' . $line;
        }

        $this->assertGreaterThan(20, count($statements), 'no statement was read out of the assessment, so the tag check means nothing');

        return $statements;
    }
}
