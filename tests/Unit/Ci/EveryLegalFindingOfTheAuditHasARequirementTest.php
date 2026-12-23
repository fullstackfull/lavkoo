<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * Every legal finding of the audit is carried by a criterion that can be checked, or says in a sentence why it asks for nothing (axis-i:858).
 *
 * The findings are the `legal-compliance` rows of the risk register, and the map from each to its criteria is docs/gcc/tools/data/legal-findings-to-requirements.json. It keeps a
 * criterion's own words and no line number, and this finds the line: a criterion reworded, withdrawn or taken out of the tracker leaves its finding with nothing, and fails here.
 *
 * A criterion written for a finding that had none is PROPOSED until it stands in the tracker. That is a state with an end: once the tracker holds it, the map still calling it
 * proposed fails, so the record cannot go on saying that a requirement is missing.
 *
 * What this does NOT check: whether a criterion covers the whole of its finding, which a reader judges, and whether it is met, which its own mark says.
 */
class EveryLegalFindingOfTheAuditHasARequirementTest extends TestCase
{
    private const MAP = 'docs/gcc/tools/data/legal-findings-to-requirements.json';

    private const REGISTER = 'docs/gcc/audits/2026-11-12-0115-discovery-01/05-gap-risk-register.md';

    private const FINDINGS = ['R-017', 'R-018', 'R-019', 'R-059', 'R-060', 'R-091', 'R-105', 'R-106', 'R-107', 'R-125', 'R-130'];

    public function test_the_map_holds_every_legal_finding_of_the_register_and_no_other(): void
    {
        $this->assertSame(self::FINDINGS, array_keys($this->severityOfEachFinding()), 'the register is a dated document: its legal findings do not change');
        $this->assertSame(self::REGISTER, $this->map()['register']);
        $this->assertSame(self::FINDINGS, array_keys($this->map()['findings']));
    }

    public function test_a_finding_has_a_criterion_or_is_only_information_and_says_why(): void
    {
        foreach ($this->map()['findings'] as $finding => $entry) {
            $criteria = array_merge($entry['carried_by'] ?? [], $entry['proposed'] ?? []);

            if (isset($entry['information'])) {
                $this->assertSame('INFO', $this->severityOfEachFinding()[$finding], "{$finding} is a risk by the register, so a sentence does not answer it");
                $this->assertSame([], $criteria, "{$finding} is both information and a requirement");
                $this->assertGreaterThan(60, strlen($entry['information']), "{$finding} does not say why nothing is asked for");

                continue;
            }

            $this->assertNotSame([], $criteria, "{$finding} is carried by no criterion");
            $this->assertNotSame('', trim($entry['finding']), "{$finding} does not say what was found");
        }
    }

    public function test_every_criterion_that_carries_a_finding_stands_once_in_the_tracker_and_is_not_withdrawn(): void
    {
        foreach ($this->map()['findings'] as $finding => $entry) {
            foreach ($entry['carried_by'] ?? [] as $criterion) {
                $marks = $this->marksOf(axis: $criterion['axis'], words: $criterion['criterion']);

                $this->assertCount(1, $marks, "{$finding}: axis {$criterion['axis']} holds this criterion " . count($marks) . " times: {$criterion['criterion']}");
                $this->assertNotSame('WITHDRAWN', $marks[0], "{$finding} is carried by a criterion that was withdrawn: {$criterion['criterion']}");
            }
        }
    }

    public function test_a_criterion_is_called_proposed_only_while_the_tracker_does_not_hold_it(): void
    {
        $findings = $this->map()['findings'];
        $this->assertNotEmpty($findings);

        foreach ($findings as $finding => $entry) {
            foreach ($entry['proposed'] ?? [] as $criterion) {
                $this->assertSame(
                    [],
                    $this->marksOf(axis: $criterion['axis'], words: $criterion['criterion']),
                    "{$finding}: the tracker holds this criterion now, so move it from `proposed` to `carried_by` in " . self::MAP . ": {$criterion['criterion']}",
                );
                $this->assertStringContainsString('#### ' . $criterion['card'] . '. ', $this->tracker(axis: $criterion['axis']), "{$finding}: its card is not in axis {$criterion['axis']}");
            }
        }
    }

    public function test_the_reader_of_the_tracker_finds_a_criterion_by_its_whole_words(): void
    {
        $this->assertCount(1, $this->marksOf(axis: 'i', words: "The audit's findings are carried into requirements that can be checked"));
        $this->assertSame([], $this->marksOf(axis: 'i', words: "The audit's findings are carried into requirements that can be"));
    }

    /** @return list<string> the marks of the criteria of an axis that say exactly these words, before the evidence in brackets */
    private function marksOf(string $axis, string $words): array
    {
        preg_match_all('/^  - \[([A-Z_ ]+)\] ' . preg_quote($words, '/') . '(?= \(| \/\/|$)/m', $this->tracker(axis: $axis), $marks);

        return $marks[1];
    }

    private function tracker(string $axis): string
    {
        $files = glob($this->root() . "/docs/gcc/tracker/axis-{$axis}-*.md") ?: [];
        $this->assertCount(1, $files, "axis {$axis} is not one file");

        return (string) file_get_contents($files[0]);
    }

    /** @return array<string, string> the severity of each legal finding of the register, by its number */
    private function severityOfEachFinding(): array
    {
        preg_match_all('/^\| (R-\d+) \| legal-compliance \| (\S+) \|/m', (string) file_get_contents($this->root() . '/' . self::REGISTER), $rows);

        return array_combine($rows[1], $rows[2]);
    }

    /** @return array{register: string, findings: array<string, array<string, mixed>>} */
    private function map(): array
    {
        return json_decode((string) file_get_contents($this->root() . '/' . self::MAP), true, flags: JSON_THROW_ON_ERROR);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
