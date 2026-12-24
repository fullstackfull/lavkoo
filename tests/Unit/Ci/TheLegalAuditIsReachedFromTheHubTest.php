<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\WalksTheDocsHub;

/**
 * The legal audit is where the people who need it can find it (the audit half of the legal review, i:857).
 *
 * Who needs it: the person who opens the hub, and the lawyer who is handed a pack. So the way there is walked from the hub by following
 * links, the pack names each document of the audit, and each document still holds the legal content it is linked for: a link that leads to
 * a file which no longer says it leads nowhere.
 */
class TheLegalAuditIsReachedFromTheHubTest extends TestCase
{
    use WalksTheDocsHub;

    private const EVIDENCE = 'audits/2026-11-12-0115-discovery-01/evidence/E06-communications-compliance-activation.md';

    private const RISKS = 'audits/2026-11-12-0115-discovery-01/05-gap-risk-register.md';

    private const QUESTIONS = 'audits/2026-11-12-1240-discovery-02-followup/04-owner-questions-q01-q50.md';

    /** What a lawyer is handed: the pack, and the record of the review it ends in. */
    private const HANDED_TO_A_LAWYER = ['reviews/R6-legal-finance-gcc-money.md', 'I2-07-LEGAL-REVIEW.md'];

    /** What was built on the audit, each naming what it answers. */
    private const BUILT_ON_THE_AUDIT = ['I2-03-LEGAL-TEXT-PUBLISHER.md', 'I2-04-STOREFRONT-LEGAL-PAGES.md', 'I2-07-LEGAL-REVIEW.md'];

    private const REVIEW_REGISTER = 'WHAT-WAITS-ON-A-HUMAN-REVIEWER.md';

    /** @return array<string, array{document: string, says: list<string>}> */
    public static function theDocumentsOfTheAudit(): array
    {
        return [
            'the audit of the legal pages' => [
                'document' => self::EVIDENCE,
                'says' => ['/^### 2\.6 الصفحات القانونية/mu', '/^\| E06-F01 \| .*الصفحات القانونية.*\| P0 \|/mu'],
            ],
            'the risk it became' => [
                'document' => self::RISKS,
                'says' => ['/^\| R-017 \| .*القانونية/mu'],
            ],
            'the question put to the owner' => [
                'document' => self::QUESTIONS,
                'says' => ['/^\| Q-16 \| .*القانونية/mu'],
            ],
        ];
    }

    /** @param list<string> $says */
    #[DataProvider('theDocumentsOfTheAudit')]
    public function test_each_document_of_the_audit_is_reached_from_the_hub_and_holds_its_legal_content(string $document, array $says): void
    {
        $this->assertArrayHasKey(
            $document,
            $this->documentsReachableFromTheHub(),
            'nobody who starts at ' . self::HUB . ' and follows links arrives at ' . $document,
        );

        foreach ($says as $content) {
            $this->assertMatchesRegularExpression($content, $this->contentsOf(document: $document), $document . ' lost its legal content');
        }
    }

    /** @param list<string> $says */
    #[DataProvider('theDocumentsOfTheAudit')]
    public function test_what_a_lawyer_is_handed_links_each_document_of_the_audit(string $document, array $says): void
    {
        foreach ([...self::HANDED_TO_A_LAWYER, ...self::BUILT_ON_THE_AUDIT] as $handed) {
            $this->assertContains($document, $this->linksIn(document: $handed), $handed . ' does not link ' . $document);
        }
    }

    public function test_what_was_built_on_the_audit_is_reached_from_the_pack_and_from_the_hub(): void
    {
        [$pack] = self::HANDED_TO_A_LAWYER;
        $reached = $this->documentsReachableFromTheHub();

        foreach ([$pack, ...self::BUILT_ON_THE_AUDIT] as $document) {
            $this->assertArrayHasKey($document, $reached, 'nobody who starts at ' . self::HUB . ' arrives at ' . $document);
        }
        $this->assertSame([], array_values(array_diff(self::BUILT_ON_THE_AUDIT, $this->linksIn(document: $pack))));
    }

    /** The register of what waits on a person sends the lawyers to the pack, so it may not say that they have none. */
    public function test_the_register_of_what_waits_on_a_reviewer_names_the_pack_for_this_audit(): void
    {
        preg_match('/^\| \[`i:590`\]\(#i590\) \|.*$/m', $this->contentsOf(document: self::REVIEW_REGISTER), $row);

        $this->assertNotSame([], $row, 'the register no longer holds the row of the legal reviews');
        $this->assertStringContainsString('| R6 ', $row[0]);
    }

    /** A walk that arrives everywhere would prove nothing about any of the documents above. */
    public function test_the_walk_does_not_arrive_at_every_document_there_is(): void
    {
        $there = array_filter(
            iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->repositoryRoot() . '/' . self::DOCS)), false),
            static fn (SplFileInfo $file): bool => $file->getExtension() === 'md',
        );

        $this->assertLessThan(count($there), count($this->documentsReachableFromTheHub()));
    }
}
