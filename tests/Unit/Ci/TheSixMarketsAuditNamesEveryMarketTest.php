<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\ComplianceClaimScanner;

/**
 * The examination of files, uploads, rollback and backups says something of each of the six markets, and its evidence is a file and a line (M2-V5).
 *
 * Whether a line number is right is AuditCitationsResolveTest's to say, and whether a file goes to the right person is said by the tests the page names.
 */
class TheSixMarketsAuditNamesEveryMarketTest extends TestCase
{
    private const AUDIT = 'docs/gcc/audits/2026-12-22-six-markets/01-files-uploads-rollback-backups.md';

    private const CITATION = '/`lavkoo:([A-Za-z0-9_\/.\-]+):\d+`/';

    public function test_every_market_has_a_row_that_answers_each_of_the_four(): void
    {
        preg_match_all('/^\| [A-Z][A-Za-z ]+ \(([A-Z]{2})\) \|(.+)\|$/m', $this->audit(), $rows);

        $this->assertSame(['SA', 'AE', 'QA', 'KW', 'BH', 'OM'], $rows[1]);
        foreach ($rows[2] as $row) {
            $this->assertCount(4, array_filter(array_map('trim', explode('|', $row))), $row);
        }
    }

    public function test_every_row_of_evidence_is_verified_by_a_file_that_is_here_or_said_to_be_unknown(): void
    {
        preg_match_all('/^\| .+ \| (.+) \| (VERIFIED|UNKNOWN|\S+) \|$/m', $this->audit(), $rows, PREG_SET_ORDER);
        $rows = array_filter($rows, static fn (array $row): bool => !in_array($row[2], ['Evidence', 'none'], true));

        $this->assertGreaterThanOrEqual(19, count($rows));
        foreach ($rows as [$row, $where, $evidence]) {
            $this->assertContains($evidence, ['VERIFIED', 'UNKNOWN'], $row);
            $this->assertSame($evidence === 'VERIFIED', preg_match_all(self::CITATION, $where, $cited) > 0, $row);
            foreach ($cited[1] as $file) {
                $this->assertFileExists($this->root() . '/' . $file);
            }
        }
    }

    public function test_the_tests_it_calls_proof_are_here(): void
    {
        preg_match_all('/`(tests\/[A-Za-z\/]+Test\.php)`/', $this->audit(), $named);

        $this->assertGreaterThanOrEqual(6, count(array_unique($named[1])));
        foreach ($named[1] as $test) {
            $this->assertFileExists($this->root() . '/' . $test);
        }
    }

    public function test_it_claims_no_compliance_and_leaves_the_place_of_the_data_to_a_lawyer(): void
    {
        $scanner = new ComplianceClaimScanner();
        $claims = array_filter(explode("\n", $this->audit()), static fn (string $line): bool => $scanner->claimsIn(text: $line) !== []);

        $this->assertSame([], array_values($claims));
        $this->assertStringContainsString('an open question for a lawyer of that country', $this->audit());
        $this->assertStringContainsString('Nothing puts back one market alone', $this->audit());
    }

    private function audit(): string
    {
        return (string) file_get_contents($this->root() . '/' . self::AUDIT);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
