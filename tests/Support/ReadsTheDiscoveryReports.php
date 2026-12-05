<?php

namespace Tests\Support;

/**
 * Reads a section or a table out of the dated Discovery-01 reports.
 *
 * Shared by the guards over those reports (`EveryDiscoveryReportStatesItsBaseAndItsUnknownsTest`,
 * `ReportOneTagsEveryFindingAndCountsThePzerosTest`, `TheDiscoveryMatricesStillResolveAgainstTheMergedTreeTest`,
 * `ThePlansThatPrecedeTheWorkStillSayHowTest`). Three details of those documents are easy to get wrong and each produced a false
 * reading while these guards were being written:
 *
 *   - A SECTION RUNS TO THE NEXT HEADING OF ITS OWN DEPTH OR SHALLOWER, not to the next heading of any depth. Report 02 splits its
 *     limits into two `###` subsections and report 07 writes its nine migration phases as `###` under section 2; a reader that stops at
 *     the first `###` calls both sections empty, which is exactly what a report that lost them would look like.
 *   - SOME REPORTS NUMBER THEIR HEADINGS AND SOME DO NOT. Report 11 writes `## 6. حدود هذا التقرير وعناصر UNKNOWN` where the other
 *     eleven write it bare, so a heading is looked up by name OR by number.
 *   - `.` AND `s` TOGETHER SWALLOW THE DOCUMENT. `/^## 1\..*$(.*?)/ms` matches to the last line break in the file, because `s` lets
 *     `.*$` cross newlines. The heading's own line is therefore read with `[^\n]*`.
 */
trait ReadsTheDiscoveryReports
{
    private const DISCOVERY_01 = 'docs/gcc/audits/2026-11-12-0115-discovery-01';

    protected function discoveryReport(string $report): string
    {
        $path = $this->discoveryDirectory() . '/' . $report;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    protected function discoveryDirectory(): string
    {
        return dirname(__DIR__, 2) . '/' . self::DISCOVERY_01;
    }

    /**
     * The body of a numbered section, `1`, `2.3` or `3.17`, whatever depth its heading is written at.
     *
     * @return string|null null when no heading carries that number
     */
    protected function reportSection(string $report, string $number): ?string
    {
        return $this->bodyUnder($this->discoveryReport($report), preg_quote(rtrim($number, '.'), '/') . '\.?[ \t]');
    }

    /**
     * The body of a section found by its heading text, with or without a number in front of it.
     *
     * @return string|null null when no heading of that name is in the report
     */
    protected function reportSectionNamed(string $report, string $heading): ?string
    {
        return $this->bodyUnder($this->discoveryReport($report), '(?:\d+\.[ \t]*)?' . preg_quote($heading, '/') . '[ \t]*$');
    }

    /** @return string|null the body between the heading the pattern matches and the next heading of its depth or shallower */
    private function bodyUnder(string $document, string $headingPattern): ?string
    {
        if (preg_match('/^(#{1,4})[ \t]*' . $headingPattern . '[^\n]*\n/mu', $document, $heading, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $depth = mb_strlen($heading[1][0]);
        $start = $heading[0][1] + strlen($heading[0][0]);
        $rest = substr($document, $start);

        if (preg_match('/^#{1,' . $depth . '}[ \t]/mu', $rest, $next, PREG_OFFSET_CAPTURE) === 1) {
            return substr($rest, 0, $next[0][1]);
        }

        return $rest;
    }

    /**
     * The body rows of every pipe table in a chunk of Markdown, with the heading row and the `|---|` rule dropped.
     *
     * @return list<list<string>>
     */
    protected function tableRows(string $section): array
    {
        $body = [];
        $afterRule = false;

        foreach (explode("\n", $section) as $line) {
            $line = trim($line);

            if (!str_starts_with($line, '|')) {
                continue;
            }
            if (preg_match('/^\|[\s|:-]+\|$/u', $line) === 1) {
                $afterRule = true;
                continue;
            }
            if ($afterRule) {
                $body[] = array_map('trim', explode('|', trim($line, '|')));
            }
        }

        return $body;
    }
}
