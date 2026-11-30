<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * Discovery-01 report 01 still states what exists, what is proposed and what is open, and tags every conclusion (M3-01).
 *
 * The requirement behind this card asks for an executive assessment in which EVERY statement carries Verified, Inferred or Unknown.
 * `docs/gcc/EXECUTIVE_ASSESSMENT.md` is the living half of that and has its own guard; report 01 is the dated half, read at
 * `lavkoo@7f42777` on 2026-11-12, and it was asserted by nothing. Three claims are made of it across the axis and all three are
 * mechanical:
 *
 *   - sections 1, 3, 4 and 7 are where it says what exists, what it found, what blocks GCC and what it recommends. A section that
 *     loses its body leaves the summary of the audit resting on its title;
 *   - every one of the sixteen findings of section 3 carries one of the three tags AND an evidence citation. An untagged finding is
 *     the defect this report's own rule exists to prevent: a reader cannot tell a thing that was read in the code from a thing that
 *     was inferred about a server nobody could see. Section 3 is prose, so the test counts the findings rather than trusting a figure;
 *   - section 4 is the P0 count, 29, split over nine categories. A table whose rows no longer sum to the total it states is worse than
 *     no table: both figures look authoritative and one of them is wrong. The sum is therefore recomputed from the rows, and the figure
 *     in the sentence above the table has to agree with it.
 *
 * The dependencies half of the third claim lives in report 12 section 2, which must still carry all ten conditions C1 to C10 with a
 * state for each; `GoNoGoTodayTest` guards the LIVING verdicts of those same ten, and this one guards that the ten were written down.
 *
 * Teeth, each confirmed red before this was committed: the tag struck from finding 13 (whose own tag is inside backticks, which is why
 * the raw finding is read and not the prose); a category row deleted from the section 4 table, so the rows summed to 26 and the
 * sentence still said 29; the body of section 7 emptied under its heading; C7 removed from report 12's table.
 */
class ReportOneTagsEveryFindingAndCountsThePzerosTest extends TestCase
{
    private const DIRECTORY = 'docs/gcc/audits/2026-11-12-0115-discovery-01';

    private const REPORT = '01-executive-summary.md';

    private const GO_NO_GO = '12-go-no-go-recommendation.md';

    /** The four sections the axis cites of report 01, with the least a body may say and still be a body. */
    private const SECTIONS = [
        1 => ['الخلاصة', 600],
        3 => ['أهم النتائج', 4000],
        4 => ['العوائق الحرجة (P0)', 800],
        7 => ['خلاصة التوصية', 800],
    ];

    /** The three tags of the requirement. No fourth word, and no adjective of progress. */
    private const TAGS = ['VERIFIED', 'INFERRED', 'UNKNOWN'];

    private const FINDINGS = 16;

    private const P_ZEROS = 29;

    private const CATEGORIES = 9;

    private const CONDITIONS = ['C1', 'C2', 'C3', 'C4', 'C5', 'C6', 'C7', 'C8', 'C9', 'C10'];

    public function test_the_four_sections_the_axis_cites_all_say_something(): void
    {
        $thin = [];
        foreach (self::SECTIONS as $number => [$heading, $least]) {
            $body = $this->numberedSection($number, self::REPORT);

            if ($body === null) {
                $thin[] = "section {$number} ({$heading}) is not a heading of the report";
                continue;
            }
            if (mb_strlen(trim($body)) < $least) {
                $thin[] = "section {$number} ({$heading}): " . mb_strlen(trim($body)) . " characters, less than {$least}";
            }
        }

        $this->assertSame([], $thin, self::REPORT . " no longer carries what is cited of it:\n  " . implode("\n  ", $thin));
    }

    public function test_the_report_marks_its_recommendations_proposed_and_grants_nothing(): void
    {
        $document = $this->read(self::REPORT);

        $this->assertStringContainsString(
            'PROPOSED',
            mb_substr($document, 0, (int) mb_strpos($document, "\n## ")),
            'The header of ' . self::REPORT . ' is where it says its recommendations are PROPOSED and are not instructions to build.',
        );
    }

    public function test_every_finding_of_section_three_carries_one_of_the_three_tags(): void
    {
        $findings = $this->findings();

        $this->assertCount(
            self::FINDINGS,
            $findings,
            'Section 3 of ' . self::REPORT . ' carried ' . self::FINDINGS . ' numbered findings when this was written; it now carries '
            . count($findings) . '. A finding that was removed is a conclusion the owner was given and no longer has.',
        );

        $untagged = [];
        foreach ($findings as $number => $finding) {
            if (preg_match('/\b(' . implode('|', self::TAGS) . ')\b/u', $finding) !== 1) {
                $untagged[] = $number;
            }
        }

        $this->assertSame(
            [],
            $untagged,
            'These findings carry none of ' . implode(' / ', self::TAGS) . ', so a reader cannot tell what was read from what was '
            . 'inferred: ' . implode(', ', $untagged),
        );
    }

    public function test_every_finding_of_section_three_points_at_its_evidence(): void
    {
        $uncited = [];
        foreach ($this->findings() as $number => $finding) {
            $citesAFile = preg_match('/`(lavkoo|lavkooapp|lavkooappseller)[:@][^`]+`/u', $finding) === 1;
            $citesAnAnnex = preg_match('/\]\(\.\/(evidence\/)?[0-9E]/u', $finding) === 1;

            if (!$citesAFile && !$citesAnAnnex) {
                $uncited[] = $number;
            }
        }

        $this->assertSame(
            [],
            $uncited,
            'These findings name neither a file of a repository nor an annex, so nothing can be re-walked: ' . implode(', ', $uncited),
        );
    }

    public function test_the_limits_section_lists_the_unknown_items_rather_than_naming_the_word(): void
    {
        $limits = $this->sectionNamed('حدود هذا التقرير وعناصر UNKNOWN', self::REPORT);
        $this->assertNotNull($limits, self::REPORT . ' has no limits-and-UNKNOWN section.');

        preg_match('/\*\*UNKNOWN[^*]*\*\*(.*?)(?=\n\*\*|\z)/su', $limits, $block);
        $this->assertNotEmpty($block, 'The limits section of ' . self::REPORT . ' has no UNKNOWN block.');

        $items = preg_match_all('/^- .+$/mu', $block[1]);

        $this->assertGreaterThanOrEqual(
            8,
            $items,
            'The limits section lists ' . $items . ' UNKNOWN items. Section 3 tags conclusions UNKNOWN and this is the list that says '
            . 'what each of them is waiting on; a short list means tagged unknowns that are nowhere enumerated.',
        );
    }

    public function test_the_critical_blockers_table_sums_to_the_total_it_states(): void
    {
        $section = $this->numberedSection(4, self::REPORT);
        $this->assertNotNull($section, 'Section 4 of ' . self::REPORT . ' is gone.');

        preg_match_all('/^\|\s*([a-z-]+)\s*\|\s*(\d+)\s*\|\s*([^|]+)\|\s*([^|]+)\|/mu', $section, $rows, PREG_SET_ORDER);

        $this->assertCount(
            self::CATEGORIES,
            $rows,
            'The P0 table of section 4 had ' . self::CATEGORIES . ' category rows and now has ' . count($rows) . '.',
        );

        $counted = 0;
        $silent = [];
        foreach ($rows as $row) {
            $counted += (int) $row[2];

            if (preg_match('/R-\d+|SEC|GIT-R/u', $row[3]) !== 1) {
                $silent[] = trim($row[1]) . ': names no risk id';
            }
            if (mb_strlen(trim($row[4])) < 15) {
                $silent[] = trim($row[1]) . ': says nothing about what opens it';
            }
        }

        $this->assertSame([], $silent, "Rows of the P0 table of section 4:\n  " . implode("\n  ", $silent));

        $this->assertSame(
            self::P_ZEROS,
            $counted,
            'The rows of the P0 table sum to ' . $counted . ' and the requirement counts ' . self::P_ZEROS . '.',
        );

        $this->assertMatchesRegularExpression(
            '/المجموع\s+' . self::P_ZEROS . '\b/u',
            $section,
            'Section 4 states a total that is not ' . self::P_ZEROS . ', while its own rows sum to ' . $counted . '.',
        );
    }

    public function test_the_dependencies_are_the_ten_conditions_of_report_twelve(): void
    {
        $section = $this->numberedSection(2, self::GO_NO_GO);
        $this->assertNotNull($section, 'Section 2 of ' . self::GO_NO_GO . ' is gone.');

        $without = [];
        foreach (self::CONDITIONS as $condition) {
            if (preg_match('/^\|\s*' . $condition . '\s*\|([^|]+)\|.*\|([^|]+)\|\s*$/mu', $section, $row) !== 1) {
                $without[] = "{$condition}: no row";
                continue;
            }
            if (mb_strlen(trim($row[1])) < 30) {
                $without[] = "{$condition}: the condition itself says almost nothing";
            }
            if (mb_strlen(trim($row[2])) < 5) {
                $without[] = "{$condition}: no state today";
            }
        }

        $this->assertSame(
            [],
            $without,
            "The ten conditions between this programme and G0 are what report 01 section 4 points at for its dependencies:\n  "
            . implode("\n  ", $without),
        );

        $this->assertStringContainsString(
            self::GO_NO_GO,
            $this->numberedSection(4, self::REPORT) ?? '',
            'Section 4 of ' . self::REPORT . ' must point at ' . self::GO_NO_GO . ', which is where the conditions are.',
        );
    }

    /** @return array<int, string> the numbered findings of section 3, keyed by the number they carry */
    private function findings(): array
    {
        $section = $this->numberedSection(3, self::REPORT);
        $this->assertNotNull($section, 'Section 3 of ' . self::REPORT . ' is gone.');

        preg_match_all('/^(\d+)\. (\*\*.*?)(?=^\d+\. \*\*|\z)/msu', $section, $found, PREG_SET_ORDER);

        $findings = [];
        foreach ($found as $finding) {
            $findings[(int) $finding[1]] = $finding[2];
        }

        return $findings;
    }

    private function numberedSection(int $number, string $report): ?string
    {
        $pattern = '/^##[ \t]*' . $number . '\.[^\n]*\n(.*?)(?=^#{1,2}[ \t]|\z)/msu';

        return preg_match($pattern, $this->read($report), $match) === 1 ? $match[1] : null;
    }

    private function sectionNamed(string $heading, string $report): ?string
    {
        $pattern = '/^##[ \t]*(?:\d+\.[ \t]*)?' . preg_quote($heading, '/') . '[ \t]*\n(.*?)(?=^#{1,2}[ \t]|\z)/msu';

        return preg_match($pattern, $this->read($report), $match) === 1 ? $match[1] : null;
    }

    private function read(string $report): string
    {
        $path = dirname(__DIR__, 3) . '/' . self::DIRECTORY . '/' . $report;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
