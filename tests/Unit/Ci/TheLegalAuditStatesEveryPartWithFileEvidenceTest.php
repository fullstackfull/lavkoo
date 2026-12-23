<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\ComplianceClaimScanner;

/**
 * The audit of the legal documents exists and answers every part its card asks for, each with a file and a line (axis-i:856).
 *
 * The first audit (E06, section 2.6) could only infer one part, the link between a text and an order, and stays as it was written. Its supplement reads the later tree, and a
 * document goes wrong by a part quietly leaving it or by a row that keeps its sentence and loses its evidence. So this holds:
 *
 *   - the parts are there in their order, and every row of every table of evidence says VERIFIED with a citation, or UNKNOWN with none, and never that something was inferred;
 *   - each part names the mechanism that does the work, and the tree still holds it;
 *   - every file of this repository it cites is still here;
 *   - it names the finding, the two risks and the question it follows;
 *   - it says the live texts are UNKNOWN, states both gaps of the link to an order, and claims no compliance.
 *
 * What it does NOT check: whether a sentence is true, and whether a line number is right. The second is AuditCitationsResolveTest's, at the commits the document names.
 */
class TheLegalAuditStatesEveryPartWithFileEvidenceTest extends TestCase
{
    private const AUDIT = 'docs/gcc/audits/2026-12-22-legal-documents/01-legal-documents.md';

    private const CITATION = '/`(lavkoo(?:app(?:seller)?)?):([A-Za-z0-9_\/.\-]+):\d+(?:-\d+)?`/';

    private const CITATIONS_SEEN = 46;

    /** The parts of the card, in order, and what each has to name. */
    private const PARTS = [
        '1. Data model' => ['storefront_legal_documents', 'storefront_legal_acceptances', 'business_pages'],
        '2. Workflow' => ['StorefrontLegalPublisher', 'StorefrontLegalReadiness', 'StorefrontLegalReview', 'LegalRecordRetention'],
        '3. Distribution to the website and the apps' => ['PageController', 'StorefrontLegalPages', 'ConfigController'],
        '4. The link to an order' => ['CheckoutLegalAcceptance', 'StorefrontLegalAcceptanceRecorder', 'OrderManager'],
        '5. Gaps' => ['accepted_documents', 'StorefrontLegalLocale'],
        '6. Questions for the owner' => [],
        '7. Limits' => [],
    ];

    private const TREES = ['app', 'config', 'database', 'routes'];

    public function test_every_part_of_the_audit_is_there_in_its_order(): void
    {
        preg_match_all('/^## (.+)$/m', $this->audit(), $headings);

        $this->assertSame(array_keys(self::PARTS), $headings[1]);
    }

    public function test_every_row_of_evidence_is_verified_by_a_file_and_a_line_or_said_to_be_unknown(): void
    {
        $without = [];
        $read = 0;

        foreach (array_slice(array_keys(self::PARTS), 0, 5) as $part) {
            $rows = $this->rowsOf(part: $part);
            $this->assertNotSame([], $rows, "\"{$part}\" holds no table of evidence");

            foreach ($rows as [$statement, $where, $evidence]) {
                $read++;
                $cites = preg_match(self::CITATION, $where) === 1;
                $isEvidence = $evidence === 'VERIFIED' ? $cites : $evidence === 'UNKNOWN' && !$cites;

                if ($statement === '' || !$isEvidence) {
                    $without[] = "{$part}: {$statement} | {$evidence}";
                }
            }
        }

        $this->assertSame([], $without, "These rows have no evidence:\n  " . implode("\n  ", $without));
        $this->assertGreaterThanOrEqual(35, $read, 'the row reader found almost none of the rows, so its answer means nothing');
        $this->assertStringNotContainsString('INFERRED', $this->audit());
    }

    public function test_each_part_names_what_does_the_work_and_the_tree_still_holds_it(): void
    {
        foreach (self::PARTS as $part => $mechanisms) {
            foreach ($mechanisms as $mechanism) {
                $this->assertStringContainsString($mechanism, $this->part(name: $part), "\"{$part}\" no longer names {$mechanism}");
                $this->assertTrue($this->isInTheTree(name: $mechanism), "{$mechanism} is in none of " . implode(', ', self::TREES));
            }
        }
    }

    public function test_every_file_of_this_repository_the_audit_cites_is_still_here(): void
    {
        preg_match_all(self::CITATION, $this->audit(), $citations, PREG_SET_ORDER);
        $gone = array_filter(
            array_unique(array_map(static fn (array $citation): string => $citation[2], array_filter($citations, static fn (array $citation): bool => $citation[1] === 'lavkoo'))),
            fn (string $path): bool => !is_file($this->root() . '/' . $path),
        );

        $this->assertSame([], array_values($gone));
        $this->assertGreaterThanOrEqual((int) (self::CITATIONS_SEEN * 0.8), count($citations), 'far fewer citations than on the day it was written');
    }

    #[DataProvider('whatTheAuditFollows')]
    public function test_the_audit_names_what_it_follows(string $name): void
    {
        $this->assertStringContainsString($name, $this->audit());
    }

    /** @return array<string, array{string}> */
    public static function whatTheAuditFollows(): array
    {
        return ['the finding' => ['E06-F01'], 'the risk of the one page for all' => ['R-017'], 'the risk of the old texts' => ['R-091'], 'the question' => ['Q-16']];
    }

    public function test_the_link_to_an_order_says_where_it_is_not_whole_and_the_live_texts_are_unknown(): void
    {
        $gaps = implode("\n", array_map(static fn (array $row): string => implode(' | ', $row), $this->rowsOf(part: '5. Gaps')));

        $this->assertStringContainsString('No page of the website sends `accepted_documents`', $gaps);
        $this->assertStringContainsString('files Arabic as `sa`', $gaps);
        $this->assertMatchesRegularExpression('/Which texts are published on the live site.*UNKNOWN/', $gaps);
    }

    public function test_the_audit_claims_no_compliance(): void
    {
        $scanner = new ComplianceClaimScanner();
        $claims = array_filter(explode("\n", $this->audit()), static fn (string $line): bool => $scanner->claimsIn(text: $line) !== []);

        $this->assertSame([], array_values($claims));
        $this->assertStringContainsString('It does not say what any law asks for', $this->audit());
    }

    /** @return list<array{string, string, string}> the rows of the tables of a part, their header and its rule aside */
    private function rowsOf(string $part): array
    {
        preg_match_all('/^\| (.+) \| (.+) \| (\S+) \|$/m', $this->part(name: $part), $rows, PREG_SET_ORDER);

        return array_values(array_map(
            static fn (array $row): array => [trim($row[1]), trim($row[2]), trim($row[3])],
            array_filter($rows, static fn (array $row): bool => $row[3] !== 'Evidence'),
        ));
    }

    private function part(string $name): string
    {
        $this->assertSame(1, preg_match('/^## ' . preg_quote($name, '/') . '\n(.*?)(?=^## |\z)/ms', $this->audit(), $part), "no part \"{$name}\"");

        return $part[1];
    }

    private function isInTheTree(string $name): bool
    {
        $directories = implode(' ', array_map(fn (string $tree): string => escapeshellarg($this->root() . '/' . $tree), self::TREES));
        exec('grep -rlF ' . escapeshellarg($name) . ' ' . $directories . ' 2>/dev/null | head -1', $found);

        return $found !== [];
    }

    private function audit(): string
    {
        $path = $this->root() . '/' . self::AUDIT;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
