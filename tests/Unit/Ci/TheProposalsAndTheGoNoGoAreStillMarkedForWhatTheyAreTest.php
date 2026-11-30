<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\ReadsTheDiscoveryReports;

/**
 * The target architecture is still marked PROPOSED, the Go/No-Go still names a verdict per track, and the gap registers still classify
 * their gaps (M3-05, M3-12, M3-15).
 *
 * These three claims are about the same thing from three sides: a document saying what it IS. The target relations of reports 03 and 04
 * are a concept and have to keep saying so, because every phase plan draws on them and a drawing that lost its PROPOSED marker reads as
 * a decision. The Go/No-Go has to keep a verdict per work track, because "Go" without a track is how a conditional Go for phase 0 turns
 * into a Go for the programme. And the two coverage-gap registers have to keep their classes, because a gap with no grade and no status
 * is a gap nobody can plan around.
 *
 * `GoNoGoTodayTest` guards the LIVING verdicts and this one guards the dated recommendation they descend from; `CoverageGapsRegisterTest`
 * guards the living gap register and this one guards the two dated ones behind it. Both pairs exist because the dated half is the half
 * nobody may rewrite, and therefore the half nothing was checking.
 *
 * Teeth, each confirmed red before this was committed: the PROPOSED marker struck from the heading of report 04 section 4; P7 removed
 * from its minimal-additions list; the (b) No-Go subsection of report 12 deleted; a phase row removed from report 12 section 3; the
 * status vocabulary struck from the method section of gap register 03b.
 */
class TheProposalsAndTheGoNoGoAreStillMarkedForWhatTheyAreTest extends TestCase
{
    use ReadsTheDiscoveryReports;

    private const OWNERSHIP_MATRIX = '03-data-ownership-isolation-matrix.md';

    private const REUSE_MATRIX = '04-preserve-extend-refactor-new-matrix.md';

    private const GO_NO_GO = '12-go-no-go-recommendation.md';

    private const FOLLOWUP = 'docs/gcc/audits/2026-11-12-1240-discovery-02-followup';

    /** The eleven minimal additions the target architecture proposes. Pinned, because one quietly dropped is a design that changed. */
    private const MINIMAL_ADDITIONS = ['P1', 'P2', 'P3', 'P4', 'P5', 'P6', 'P7', 'P8', 'P9', 'P10', 'P11'];

    /** The three tracks report 12 gives a verdict to: phase 0, any implementation phase, and the three repositories. */
    private const TRACKS = ['1.1', '1.2', '1.3'];

    private const PHASES_JUDGED = 18;

    /**
     * The two dated coverage-gap registers, with the number of identified gap rows each carried on 2026-11-30 as a floor. The figures
     * are MEASURED here and are not the ones the card quoted: the card said 149 and 137, and the rows whose first cell is a gap id are
     * 146 and 137. The three are rows written in another shape; the floor is what can be counted the same way twice.
     */
    private const REGISTERS = [
        '03a-coverage-gaps-e01-e11.md' => 146,
        '03b-coverage-gaps-e12-e23.md' => 137,
    ];

    public function test_the_target_relations_are_still_drawn_and_still_marked_proposed(): void
    {
        $relations = $this->reportSection(self::OWNERSHIP_MATRIX, '4.1');
        $this->assertNotNull($relations, 'Section 4.1 of ' . self::OWNERSHIP_MATRIX . ' is the target relation diagram.');

        $this->assertStringContainsString(
            'mermaid',
            $relations,
            'Section 4.1 is the drawing itself; without the graph the section is a caption.',
        );

        $this->assertStringContainsString(
            'PROPOSED',
            $relations,
            'The target relations are a concept. Every phase plan draws on them, and a drawing that lost its PROPOSED marker reads as '
            . 'a decision nobody took.',
        );

        $additions = $this->reportSection(self::OWNERSHIP_MATRIX, '4.2');
        $this->assertNotNull($additions, 'Section 4.2 of ' . self::OWNERSHIP_MATRIX . ' is the minimal additions.');
        $this->assertStringContainsString('PROPOSED', $additions, 'Section 4.2 must stay marked PROPOSED too.');
    }

    public function test_the_eleven_minimal_additions_are_still_proposed_as_a_concept(): void
    {
        $document = $this->discoveryReport(self::REUSE_MATRIX);

        $this->assertMatchesRegularExpression(
            '/^## 4\.[^\n]*\(PROPOSED\)/mu',
            $document,
            'The heading of section 4 of ' . self::REUSE_MATRIX . ' is where its eleven additions are marked PROPOSED. The marker is '
            . 'in the heading and not in the body, which is why a body-only reader would call this criterion unmet.',
        );

        $section = $this->reportSection(self::REUSE_MATRIX, '4');
        $this->assertNotNull($section, 'Section 4 of ' . self::REUSE_MATRIX . ' is gone.');

        $absent = [];
        foreach (self::MINIMAL_ADDITIONS as $addition) {
            if (preg_match('/\b' . $addition . '\b/u', $section) !== 1) {
                $absent[] = $addition;
            }
        }

        $this->assertSame(
            [],
            $absent,
            'These minimal additions are no longer proposed: ' . implode(', ', $absent) . '. The set is pinned because one quietly '
            . 'dropped is a target architecture that changed without anybody saying so.',
        );
    }

    public function test_the_go_no_go_names_a_verdict_per_track_and_numbers_what_it_waits_on(): void
    {
        $document = $this->discoveryReport(self::GO_NO_GO);

        $silent = [];
        foreach (self::TRACKS as $track) {
            if (preg_match('/^### ' . preg_quote($track, '/') . '[ \t]([^\n]*)/mu', $document, $heading) !== 1) {
                $silent[] = "{$track}: no subsection";
                continue;
            }
            $body = $this->reportSection(self::GO_NO_GO, $track);

            if ($body === null || mb_strlen(trim($body)) < 250) {
                $silent[] = "{$track}: a verdict and almost no reasoning";
                continue;
            }

            // The verdict may be in the heading or in the body. Track (a) and (b) carry it in the heading ("Go مشروط", "No-Go"); track
            // (c) is "the three repositories" and gives a verdict to each one inside its body, which is the right shape for it.
            if (preg_match('/No-Go|Go/u', $heading[1] . ' ' . $body) !== 1) {
                $silent[] = "{$track}: neither its heading nor its body carries a verdict";
            }
        }

        $this->assertSame(
            [],
            $silent,
            "A verdict without a track is how a conditional Go for phase 0 becomes a Go for the programme:\n  "
            . implode("\n  ", $silent),
        );

        $this->assertMatchesRegularExpression(
            '/C1 إلى C9|C1 إلى C10|C1[-–]C10/u',
            $document,
            'Each verdict has to point at the numbered preconditions it waits on, which are the C1 to C10 of section 2.',
        );
    }

    public function test_every_implementation_phase_is_judged_with_what_blocks_it(): void
    {
        $readiness = $this->reportSection(self::GO_NO_GO, '3');
        $this->assertNotNull($readiness, 'Section 3 of ' . self::GO_NO_GO . ' is the readiness of the phases.');

        $rows = [];
        foreach ($this->tableRows($readiness) as $row) {
            if (preg_match('/^\**(\d+)/u', $row[0], $phase) !== 1) {
                continue;
            }
            $rows[] = $row;
        }

        $this->assertCount(
            self::PHASES_JUDGED,
            $rows,
            'The readiness table judged ' . self::PHASES_JUDGED . ' phases and now judges ' . count($rows) . '.',
        );

        $silent = [];
        foreach ($rows as $row) {
            if (count($row) < 3) {
                $silent[] = trim($row[0]) . ': fewer columns than phase, recommendation, blocking questions';
                continue;
            }
            if (preg_match('/No-Go|Go/u', $row[1]) !== 1) {
                $silent[] = trim($row[0]) . ': no verdict';
            }
            if (mb_strlen(trim($row[2])) < 2) {
                $silent[] = trim($row[0]) . ': nothing about what blocks it';
            }
        }

        $this->assertSame([], $silent, "Rows of the readiness table:\n  " . implode("\n  ", $silent));
    }

    public function test_both_gap_registers_still_classify_their_gaps(): void
    {
        $thin = [];

        foreach (self::REGISTERS as $register => $leastRows) {
            $path = dirname(__DIR__, 3) . '/' . self::FOLLOWUP . '/' . $register;

            if (!is_file($path)) {
                $thin[] = "{$register}: not in the tree";
                continue;
            }

            $document = (string) file_get_contents($path);

            foreach (['الدرجة', 'الحالة'] as $vocabulary) {
                if (preg_match('/^- \*\*' . preg_quote($vocabulary, '/') . ':?\*\*/mu', $document) !== 1) {
                    $thin[] = "{$register}: its method section no longer declares **{$vocabulary}**";
                }
            }

            $gaps = $this->gapRowsOf($document);

            if (count($gaps) < $leastRows) {
                $thin[] = "{$register}: " . count($gaps) . " identified gap rows, fewer than the {$leastRows} it carried";
            }

            $ungraded = [];
            foreach ($gaps as $id => $row) {
                if (preg_match('/\bP[012]\b/u', implode(' ', $row)) !== 1) {
                    $ungraded[] = $id;
                }
            }

            if (count($ungraded) > 5) {
                $thin[] = "{$register}: " . count($ungraded) . ' gaps carry no grade: ' . implode(', ', array_slice($ungraded, 0, 6));
            }
        }

        $this->assertSame(
            [],
            $thin,
            "A gap with no grade and no status is a gap nobody can plan around:\n  " . implode("\n  ", $thin),
        );
    }

    public function test_the_two_registers_between_them_cover_every_evidence_annex(): void
    {
        $covered = [];

        foreach (array_keys(self::REGISTERS) as $register) {
            $document = (string) file_get_contents(dirname(__DIR__, 3) . '/' . self::FOLLOWUP . '/' . $register);

            foreach (array_keys($this->gapRowsOf($document)) as $id) {
                if (preg_match('/(E\d\d)/u', $id, $annex) === 1) {
                    $covered[$annex[1]] = true;
                }
            }
        }

        $absent = [];
        foreach (range(1, 23) as $number) {
            $annex = 'E' . str_pad((string) $number, 2, '0', STR_PAD_LEFT);
            if (!array_key_exists($annex, $covered)) {
                $absent[] = $annex;
            }
        }

        $this->assertSame(
            [],
            $absent,
            'The two registers are split E01 to E11 and E12 to E23, so between them every evidence annex has to have at least one gap '
            . 'row. These annexes have none, which means either the annex was perfect or its gaps were never registered: '
            . implode(', ', $absent),
        );
    }

    /**
     * The rows of a register whose first cell is a gap id, keyed by that id.
     *
     * @return array<string, list<string>>
     */
    private function gapRowsOf(string $document): array
    {
        $rows = [];

        foreach (explode("\n", $document) as $line) {
            $line = trim($line);
            if (!str_starts_with($line, '|')) {
                continue;
            }

            $cells = array_map('trim', explode('|', trim($line, '|')));

            if (preg_match('/^G\d?-?E\d\d-\d+/u', $cells[0]) === 1) {
                $rows[$cells[0]] = $cells;
            }
        }

        return $rows;
    }
}
