<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\WalksTheDocsHub;

/**
 * M2-V1: every existing feature is classified as one of SIX classes before it is designed, and the classification is where a designer looks.
 *
 * The classification itself is Discovery-01 report 04, which is Arabic, dated, and not rewritten -- and whose own key defines FIVE classes.
 * Five of the requirement's six are there under another name; the sixth, Unknown / Requires Verification, is not a class in the report at
 * all, and what is unknown is written inside the rows instead. That is the failure this guards: a row that carries an unknown also carries a
 * class, and a class reads as a decision.
 *
 * So `REUSE_CLASSIFICATION.md` is the key, and these cases hold it to what it claims:
 *
 *  - the six classes are named, and exactly six;
 *  - each of report 04's five is mapped onto one of them, so the mapping cannot quietly lose one;
 *  - every line of report 04 the register cites really carries an unknown there, and every line that carries one is in the register -- a
 *    citation that drifts is the one failure a reader cannot see;
 *  - every row of the register says who can settle it, which is the part a class never says;
 *  - and both documents are reached by following links from the hub, the way a reader arrives.
 */
class ReuseClassificationIsTheSixClassesTest extends TestCase
{
    use WalksTheDocsHub;

    private const KEY = 'REUSE_CLASSIFICATION.md';

    private const REPORT = 'audits/2026-11-12-0115-discovery-01/04-preserve-extend-refactor-new-matrix.md';

    /** The six the requirement names, in the requirement's own words. */
    private const CLASSES = [
        'Reuse As-Is',
        'Extend Existing',
        'Refactor Carefully',
        'New Capability Required',
        'Dependent on Open PR',
        'Unknown / Requires Verification',
    ];

    /** The template a person filling in a pull request meets, which is the one place the class is ASKED for. */
    private const PULL_REQUEST_TEMPLATE = '.github/PULL_REQUEST_TEMPLATE.md';

    /** The five report 04's own key defines, each of which has to be mapped onto one of the six. */
    private const REPORT_CLASSES = ['Preserve', 'Extend', 'Refactor', 'New', 'Dependent-On-PR'];

    /** How report 04 writes an unknown, in Arabic and in English. */
    private const UNKNOWN_MARKERS = ['UNKNOWN', 'غير معلوم', 'غير محسوم'];

    public function test_the_key_names_the_six_classes_the_requirement_names(): void
    {
        $text = $this->contentsOf(document: self::KEY);

        foreach (self::CLASSES as $class) {
            $this->assertStringContainsString($class, $text, "the key does not name the class '{$class}'");
        }

        $this->assertCount(6, self::CLASSES, 'the requirement names six classes; this list is what the cases above check');
    }

    /**
     * axis-m:947: a feature is classified BEFORE it is designed, and the row's own measurement said what was missing -- "no test, CI step or
     * pull request template on any of the 142 origin branches asks for a class before a design". The order HELD for what exists (report 04
     * was committed at 2026-11-12 00:12 UTC, before the earliest commit that is not on `main`), and nothing kept it.
     *
     * A template cannot make a decision happen earlier; what it can do is make the class a question that has to be answered, and make the
     * ANSWER say where the class was recorded and when. That second field is the whole of it: a class decided while writing the pull request
     * is not a class that came first, and the template says so in as many words, so "decided here" is an answer a reader can act on rather
     * than a box quietly ticked.
     */
    public function test_the_pull_request_template_asks_for_the_class_and_for_where_it_was_recorded(): void
    {
        $template = $this->theTemplate();

        foreach (self::CLASSES as $class) {
            $this->assertStringContainsString(
                $class,
                $template,
                self::PULL_REQUEST_TEMPLATE . " does not offer the class '" . $class . "'. A template that offers five of the six makes the "
                . 'missing one unaskable, and the sixth is the one that means the class is not yet a decision.',
            );
        }

        $this->assertSame(
            count(self::CLASSES),
            substr_count($template, '- [ ] **'),
            'Each of the six is offered as a box and nothing else is. A seventh box is a class the requirement does not have; a missing one '
            . 'is a class that cannot be chosen.',
        );

        $this->assertMatchesRegularExpression(
            '/[Ww]here the class was recorded/u',
            $template,
            'The template has to ask WHERE the class was recorded, not only which it is. Without that field the answer is a tick, and a tick '
            . 'says nothing about whether the class came before the design -- which is the whole of this criterion.',
        );

        $this->assertMatchesRegularExpression(
            '/and when|with its date/u',
            $template,
            'And when. The date is what places the class against the work, and it is the field M2-19 measured the order with.',
        );

        $this->assertLessThan(
            strpos($template, '## What this changes'),
            (int) strpos($template, '## Reuse class'),
            'The class is asked for BEFORE what changed. A template that asks what was built and then asks which class it is has the order '
            . 'of this requirement backwards on the page a person actually fills in.',
        );
    }

    public function test_each_of_report_04s_five_classes_is_mapped_onto_one_of_the_six(): void
    {
        $mapped = [];

        foreach ($this->mappingRows() as $cells) {
            $reportClass = trim($cells[1], '` ');

            $this->assertContains(
                trim($cells[0], '* '),
                self::CLASSES,
                "the mapping's first column is not one of the six classes: {$cells[0]}",
            );

            if (in_array($reportClass, self::REPORT_CLASSES, true)) {
                $mapped[] = $reportClass;
            }
        }

        $this->assertSame(self::REPORT_CLASSES, $mapped, "report 04's five classes are not each mapped exactly once onto one of the six");
    }

    public function test_the_sixth_class_is_the_one_report_04_does_not_have(): void
    {
        $keyOfTheReport = $this->linesOfTheReport(from: 17, to: 26);

        foreach (self::REPORT_CLASSES as $class) {
            $this->assertStringContainsString($class, $keyOfTheReport, "report 04's key no longer defines {$class}, so the mapping is out of date");
        }

        $this->assertStringNotContainsString(
            'Requires Verification',
            $keyOfTheReport,
            'report 04 now defines the sixth class itself, which is a better outcome than this key -- fold the register into it and retire this guard',
        );
    }

    /** A citation that drifts is the one failure a reader of the register cannot see for themselves. */
    public function test_every_report_line_the_register_cites_really_carries_an_unknown(): void
    {
        $lines = explode("\n", $this->contentsOf(document: self::REPORT));
        $cited = $this->citedReportLines();

        $this->assertNotSame([], $cited, 'the register cites no line of report 04, so there is nothing here to check');

        foreach ($cited as $number) {
            $this->assertArrayHasKey($number - 1, $lines, "the register cites line {$number} of report 04, which has " . count($lines) . ' lines');
            $this->assertTrue(
                $this->carriesAnUnknown($lines[$number - 1]),
                "the register cites line {$number} of report 04 as carrying an unknown, and it does not: " . mb_substr(trim($lines[$number - 1]), 0, 120),
            );
        }
    }

    public function test_every_row_of_report_04_that_carries_an_unknown_is_in_the_register(): void
    {
        $missing = array_diff($this->reportRowsCarryingAnUnknown(), $this->citedReportLines());

        $this->assertSame(
            [],
            array_values($missing),
            'rows of report 04 carry an unknown and are in no register, so their class still reads as a decision: lines '
            . implode(', ', $missing),
        );
    }

    public function test_every_row_of_the_register_says_who_can_settle_it(): void
    {
        $rows = $this->registerRows();

        $this->assertGreaterThanOrEqual(11, count($rows), 'the register holds fewer rows than report 04 has unknowns');

        foreach ($rows as $number => $cells) {
            $this->assertNotSame('', trim(end($cells)), "the register's row for report 04 line {$number} does not say who can settle it");
        }
    }

    public function test_the_key_and_the_classification_are_both_reached_by_following_links_from_the_hub(): void
    {
        $reached = $this->documentsReachableFromTheHub();

        $this->assertArrayHasKey(self::KEY, $reached, 'nothing a reader opens leads to the six-class key');
        $this->assertArrayHasKey(self::REPORT, $reached, 'nothing a reader opens leads to the classification itself');
        $this->assertContains(self::KEY, $this->linksIn(document: self::HUB), 'the hub must name the key among the documents a reader opens');
        $this->assertArrayNotHasKey('NO_DOCUMENT_LINKS_THIS.md', $reached, 'the walk reaches names that are in no link at all');
    }

    /** @return list<list<string>> the rows of the key's mapping table, cells trimmed */
    private function mappingRows(): array
    {
        $rows = [];

        foreach (explode("\n", $this->contentsOf(document: self::KEY)) as $line) {
            if (!str_starts_with(trim($line), '|')) {
                continue;
            }

            $cells = array_map('trim', explode('|', trim($line, "| \t")));

            if (count($cells) === 3 && in_array(trim($cells[1], '`* '), [...self::REPORT_CLASSES, '*no class*'], true)) {
                $rows[] = $cells;
            }
        }

        $this->assertNotSame([], $rows, 'no mapping row was read out of the key, so everything below means nothing');

        return $rows;
    }

    /**
     * The register's rows, by the report-04 line each is about.
     *
     * @return array<int, list<string>>
     */
    private function registerRows(): array
    {
        $rows = [];

        foreach (explode("\n", $this->contentsOf(document: self::KEY)) as $line) {
            if (preg_match('/^\|\s*(\d+)\s*\|/', trim($line), $match) !== 1) {
                continue;
            }

            $rows[(int) $match[1]] = array_map('trim', explode('|', trim($line, "| \t")));
        }

        return $rows;
    }

    /** @return list<int> the lines of report 04 the register is about, in order */
    private function citedReportLines(): array
    {
        $lines = array_keys($this->registerRows());
        sort($lines);

        return $lines;
    }

    /** @return list<int> every line of report 04 that is a table row and carries an unknown, the key's own definitions aside */
    private function reportRowsCarryingAnUnknown(): array
    {
        $found = [];
        $lines = explode("\n", $this->contentsOf(document: self::REPORT));

        foreach ($lines as $index => $line) {
            $number = $index + 1;

            if ($number >= 17 && $number <= 26) {
                continue;
            }

            if (str_starts_with(trim($line), '|') && $this->carriesAnUnknown($line)) {
                $found[] = $number;
            }
        }

        return $found;
    }

    private function carriesAnUnknown(string $line): bool
    {
        foreach (self::UNKNOWN_MARKERS as $marker) {
            if (str_contains($line, $marker)) {
                return true;
            }
        }

        return false;
    }

    private function theTemplate(): string
    {
        $path = $this->repositoryRoot() . '/' . self::PULL_REQUEST_TEMPLATE;
        $this->assertFileExists($path, self::PULL_REQUEST_TEMPLATE . ' is the one place a pull request is asked for the class');

        return (string) file_get_contents($path);
    }

    private function linesOfTheReport(int $from, int $to): string
    {
        $lines = explode("\n", $this->contentsOf(document: self::REPORT));

        return implode("\n", array_slice($lines, $from - 1, $to - $from + 1));
    }
}
