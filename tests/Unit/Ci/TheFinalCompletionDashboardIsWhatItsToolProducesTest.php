<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\WalksTheDocsHub;

/**
 * `docs/gcc/FINAL_COMPLETION_DASHBOARD.md` is the owner's one page for "where has the project reached". It was asked for in the final
 * completion directive, point 6, under one rule that is the whole reason this guard exists: no percentage without a measurable basis.
 *
 * What can go wrong with such a page, and what each case here holds:
 *
 *  - **It goes stale.** A criterion raised to MET changes every figure on it and nothing would notice. So the page is GENERATED and this
 *    runs the generator in `--check` mode. This programme has been bitten twice -- `AFTER-THE-MERGE-WHAT-IS-ACTIONABLE.md` was written
 *    against 130 CODED and 89 MISSING and three merges later described a world that no longer existed.
 *  - **Its figures stop agreeing with the tracker they claim to be counted from.** The page states the totals as a fraction, not only as
 *    a percentage, so this re-counts the tracker itself and asserts the numerator and denominator the page prints are the real ones. A
 *    generator that is wrong in the same way twice passes `--check` and fails here.
 *  - **A percentage appears with nothing to check it against.** Every percentage on the page must sit beside the count it was taken
 *    from, which is what makes it a measurement rather than an estimate. A bare figure fails this.
 *  - **Nobody reads it.** A dashboard is only a dashboard if a reader arriving at the hub gets to it, the rule
 *    {@see TheBlockedListIsWhatItsToolProducesTest} applies to the blocked list.
 *
 * What this does NOT check is whether a criterion marked MET really is met -- that is `AuditCitationsResolveTest`'s question and
 * `TheCitedCiJobsAreRealAndGreenTest`'s. This checks that the page reports the marks honestly, not that the marks are right.
 */
class TheFinalCompletionDashboardIsWhatItsToolProducesTest extends TestCase
{
    private const DASHBOARD = 'FINAL_COMPLETION_DASHBOARD.md';

    private const TOOL = 'docs/gcc/tools/build_final_completion_dashboard.php';

    use WalksTheDocsHub;

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    public function test_the_dashboard_is_what_its_tool_produces(): void
    {
        $command = sprintf(
            '%s %s --check 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($this->repositoryRoot() . '/' . self::TOOL),
        );

        exec($command, $output, $status);

        $this->assertSame(
            0,
            $status,
            "the committed dashboard is not what the generator produces, so it has drifted from what it is counted from. THIS IS THE "
            . "GUARD DOING ITS JOB: a criterion moved, or a G0 verdict, or a market's active flag. The fix is ONE COMMAND:\n  php "
            . self::TOOL . "\n" . implode("\n", $output),
        );
    }

    /**
     * The headline fractions are re-counted here off the axis files, rather than trusted because the generator printed them.
     *
     * `--check` only proves the file and the tool agree; it cannot see a tool that counts the wrong thing. So this counts the tracker a
     * second time, by a second piece of code, and requires the page's own numerator and denominator to be those numbers.
     */
    public function test_the_headline_figures_are_the_tracker_recounted(): void
    {
        $counted = $this->criterionCounts();
        $metAndCoded = $counted['MET'] + $counted['CODED'];
        $criteria = array_sum($counted);
        $dashboard = $this->dashboard();

        $this->assertStringContainsString(
            sprintf('(%s of %s acceptance criteria are MET or CODED)', number_format($metAndCoded), number_format($criteria)),
            $dashboard,
            'the dashboard does not state code completion as the fraction this test counts off the axis files ('
            . number_format($metAndCoded) . ' of ' . number_format($criteria) . '), so its headline figure and the tracker disagree',
        );

        $this->assertStringContainsString(
            sprintf('(%s of %s are MET)', number_format($counted['MET']), number_format($criteria)),
            $dashboard,
            'the dashboard does not state the proven figure as the fraction this test counts off the axis files ('
            . number_format($counted['MET']) . ' of ' . number_format($criteria) . ')',
        );

        $this->assertStringContainsString(
            '| **total** | **' . $this->requirementCount() . '** | **' . number_format($criteria) . '**',
            $dashboard,
            'the axis table does not total to the ' . $this->requirementCount() . ' requirements and ' . number_format($criteria)
            . ' criteria this test counts off the axis files',
        );
    }

    /**
     * Every percentage on the page sits beside the count it came from.
     *
     * The per-axis percentages are in a table whose own row carries the counts they are taken from, so a percentage in a table row is
     * read as accounted for. A percentage in PROSE is the one that can be an estimate, and each of those must have a count in the same
     * paragraph. That is the directive's rule made checkable: a reader must be able to divide.
     */
    public function test_no_percentage_stands_without_the_count_it_was_taken_from(): void
    {
        $paragraphs = preg_split('/\n\s*\n/', $this->dashboard()) ?: [];

        foreach ($paragraphs as $paragraph) {
            if (str_starts_with(trim($paragraph), '|') || preg_match('/\d+\.\d%|\d+%/', $paragraph) !== 1) {
                continue;
            }

            $this->assertMatchesRegularExpression(
                '/\d[\d,]* (?:of|G0 items)/',
                $paragraph,
                "a percentage appears in prose with no count beside it, so a reader cannot check it:\n" . trim($paragraph),
            );
        }
    }

    public function test_the_dashboard_is_reached_by_following_links_from_the_hub(): void
    {
        $reached = $this->documentsReachableFromTheHub();

        $this->assertArrayHasKey(
            self::DASHBOARD,
            $reached,
            'nothing a reader opens leads to ' . self::DASHBOARD . ', so the one page that says where the project has reached is not '
            . 'where it is read. Reached from the hub: ' . implode(', ', array_keys($reached)),
        );
    }

    private function dashboard(): string
    {
        $path = $this->repositoryRoot() . '/docs/gcc/' . self::DASHBOARD;

        $this->assertFileExists($path, 'the dashboard the directive asked for is not in the repository');

        return (string) file_get_contents($path);
    }

    /**
     * The criteria of every axis file, counted by status.
     *
     * @return array{MET:int, CODED:int, MISSING:int, BLOCKED:int}
     */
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
