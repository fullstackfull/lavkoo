<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The figures at the top of each of the thirteen axis files are a count of that file's own criteria.
 *
 * Every one of them was stale on 2026-12-17: nine carried the generator's 2026-11-23 or 2026-11-29 figures and four carried none.
 * Axis A told a reader "MET 93, CODED 25, MISSING 55" over cards that held MET 161, CODED 8, MISSING 4 -- an axis reported as 54%
 * proven that is 93% proven. Nothing could have noticed, because the header was typed once and every correction since was written
 * into a card. A reader who opens an axis file reads the header first, so a stale header is a wrong answer to the owner's question.
 *
 * `docs/gcc/tools/build_axis_headers.php` derives the header from the file's own `  - [STATE]` lines and `#### ID.` cards, and this
 * holds it to three things:
 *
 *  - **The committed header is what the tool writes.** `--check` mode, the same shape as {@see TheFinalCompletionDashboardIsWhatItsToolProducesTest}.
 *  - **The tool and `count.php` count the same lines.** Two counters over one set of files is how figures drift apart, and `count.php`
 *    is the one every published figure of this programme comes from -- its own reading is proved against a hand-countable fixture by
 *    {@see TheCounterEveryFigureComesFromCountsWhatItSaysItDoesTest}. So this requires the headers to agree with it, per axis, which
 *    makes the second counter safe rather than a second opinion.
 *  - **No percentage stands without the fraction it was taken from.** The directive's rule, applied to the header: a reader must be
 *    able to divide. Release readiness is deliberately absent, because nothing in an axis file measures it.
 */
class EveryAxisHeaderIsTheCountOfItsOwnCriteriaTest extends TestCase
{
    private const TOOL = 'docs/gcc/tools/build_axis_headers.php';

    private const COUNTER = 'docs/gcc/audits/2026-11-24-post-merge-assessment/count.php';

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    public function test_every_header_is_the_count_its_tool_writes(): void
    {
        exec($this->php(self::TOOL) . ' --check 2>&1', $output, $status);

        $this->assertSame(
            0,
            $status,
            "an axis header is not the count of its own criteria, so the first thing a reader of that file sees is wrong. THIS IS THE "
            . "GUARD DOING ITS JOB: a criterion moved and the header above it did not. The fix is ONE COMMAND:\n  php " . self::TOOL
            . "\n" . implode("\n", $output),
        );
    }

    public function test_the_headers_agree_with_the_counter_every_published_figure_comes_from(): void
    {
        $counted = $this->whatTheCounterPrints();

        $this->assertCount(13, $counted, 'count.php did not print a row for each of the thirteen axes: ' . implode(', ', array_keys($counted)));

        foreach ($this->headers() as $axis => $header) {
            $this->assertArrayHasKey($axis, $counted, "count.php printed no row for axis $axis, which has an axis file");

            $this->assertSame(
                $counted[$axis],
                $this->figuresIn($header),
                "the header of axis $axis and count.php disagree about that axis. The two counters have drifted apart, so a published "
                . "figure and the file it is counted from no longer say the same thing:\n" . $header,
            );
        }
    }

    public function test_no_header_states_a_percentage_without_the_fraction_it_came_from(): void
    {
        foreach ($this->headers() as $axis => $header) {
            $withFraction = preg_match_all('/\d[\d.]*% \(\d[\d,]* of \d[\d,]*\)/', $header);

            $this->assertSame(
                substr_count($header, '%'),
                $withFraction,
                "axis $axis states a percentage with no count beside it, so a reader cannot check it:\n" . $header,
            );
            $this->assertSame(2, $withFraction, "axis $axis does not state exactly the two measured percentages:\n" . $header);
            $this->assertStringContainsString(
                'FINAL_COMPLETION_DASHBOARD.md',
                $header,
                "axis $axis does not point a reader at where launch readiness is counted, which an axis file cannot measure",
            );
        }
    }

    /**
     * The two header paragraphs of each axis file -- the figures and where launch readiness is counted -- by axis letter.
     *
     * @return array<string, string>
     */
    private function headers(): array
    {
        $files = glob($this->repositoryRoot() . '/docs/gcc/tracker/axis-*.md') ?: [];

        $this->assertCount(13, $files, 'the tracker does not hold thirteen axis files');

        $headers = [];
        foreach ($files as $path) {
            $paragraphs = preg_split('/\n\s*\n/', (string) file_get_contents($path)) ?: [];
            $title = trim($paragraphs[0] ?? '');

            $this->assertMatchesRegularExpression('/^# Axis ([A-M]):/', $title, "$path does not open with an axis title");
            preg_match('/^# Axis ([A-M]):/', $title, $found);

            $headers[$found[1]] = trim(($paragraphs[1] ?? '') . "\n\n" . ($paragraphs[2] ?? ''));
        }

        return $headers;
    }

    /**
     * The five figures a header states.
     *
     * @return array{requirements:int, criteria:int, MET:int, CODED:int, MISSING:int}
     */
    private function figuresIn(string $header): array
    {
        $pattern = '/Requirements: (\d+)\. Acceptance criteria: (\d+) \(MET (\d+), CODED (\d+), MISSING (\d+), BLOCKED (\d+)\)/';

        $this->assertMatchesRegularExpression($pattern, $header, "a header does not state its figures in the shape the tool writes:\n" . $header);
        preg_match($pattern, $header, $found);

        return [
            'requirements' => (int) $found[1],
            'criteria' => (int) $found[2],
            'MET' => (int) $found[3],
            'CODED' => (int) $found[4],
            'MISSING' => (int) $found[5],
        ];
    }

    /**
     * The per-axis rows of `count.php`, by axis letter.
     *
     * @return array<string, array{requirements:int, criteria:int, MET:int, CODED:int, MISSING:int}>
     */
    private function whatTheCounterPrints(): array
    {
        exec($this->php(self::COUNTER) . ' 2>&1', $output, $status);

        $this->assertSame(0, $status, "the counter every published figure comes from did not run:\n" . implode("\n", $output));

        $rows = [];
        foreach ($output as $line) {
            if (preg_match('/^([A-M])\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s/', $line, $found) !== 1) {
                continue;
            }

            $rows[$found[1]] = [
                'requirements' => (int) $found[2],
                'criteria' => (int) $found[3],
                'MET' => (int) $found[4],
                'CODED' => (int) $found[5],
                'MISSING' => (int) $found[6],
            ];
        }

        return $rows;
    }

    private function php(string $script): string
    {
        return escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($this->repositoryRoot() . '/' . $script);
    }
}
