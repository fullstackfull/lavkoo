<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\WalksTheDocsHub;

/**
 * The action on detection of a secret or of personal data is written down, for all three repositories, and says the same thing the
 * scanner does (M1-V2, triage item SEC-E21-04 step 6).
 *
 * A scan without a defined action is half a control: the job goes red, and whoever reads it decides on the spot -- which is how a found
 * secret ends up pasted into a pull request comment, or re-run until it passes, or quietly rotated by somebody who was not authorised to
 * rotate anything. Before this guard the action existed for the BACKEND only, and in passing: the scanner's own closing lines and a
 * paragraph of `docs/integrations/security-findings.md`. For the seller and the customer apps there was nothing at all.
 *
 * Two halves are checked, because a document about code drifts from the code:
 *
 *  - the document says what the requirement asks (all three repositories, who is told, that the value is never published, that rotation
 *    stays the owner's under DR-1, where a false alarm goes), and a reader of the hub arrives at it;
 *  - the SCANNER still behaves the way the document describes: non-zero on a finding, silent about what it matched, and pointing at the
 *    allow file the document names.
 *
 * It reads files and runs no database, so it sits with the other guards in `tests/Unit/Ci`.
 */
class ActionOnSecretDetectionIsWrittenDownTest extends TestCase
{
    use WalksTheDocsHub;

    private const DOCUMENT = 'SECRET-SCAN-ACTION-ON-DETECTION.md';

    private const SCANNER = 'scripts/ci/leak-guard.php';

    private const ALLOW_FILE = 'scripts/ci/leak-guard-allow.json';

    /** The three repositories the requirement covers. A document that describes the backend alone is what this guard exists to refuse. */
    private const REPOSITORIES = ['fullstackfull/lavkoo', 'fullstackfull/lavkooapp', 'fullstackfull/lavkooappseller'];

    /**
     * What the action has to say, and the words that make it that statement rather than a sentence about it.
     *
     * @return array<string, array{0: string, 1: list<string>}> what is required => itself, and the phrases that say it
     */
    public static function theActionHasToSay(): array
    {
        $required = [
            'the matched value is never published' => ['never printed', 'quote the value'],
            'the finding is not pasted anywhere readable' => ['Do not paste the finding'],
            'a re-run is not the answer' => ['Do not re-run the job'],
            'a false alarm goes in the allow file with a reason' => [self::ALLOW_FILE, 'reasoned'],
            'real data is reported to the owner privately' => ['tell the owner privately'],
            'rotation stays the owner\'s, under DR-1' => ['DR-1', 'no rotation, revocation or replacement now'],
            'removal alone is not enough, because the commit is published' => ['published history'],
            'the branch does not advance on a red scan, and history is not rewritten' => ['never a force-push'],
            'the limits are stated rather than implied' => ['pre-existing whole-history findings', 'unprotected'],
        ];
        $cases = [];

        foreach ($required as $requirement => $phrases) {
            $cases[$requirement] = [$requirement, $phrases];
        }

        return $cases;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('theActionHasToSay')]
    public function test_the_document_states_each_part_of_the_action(string $requirement, array $phrases): void
    {
        $text = $this->contentsOf(document: self::DOCUMENT);

        foreach ($phrases as $phrase) {
            $this->assertStringContainsString(
                $phrase,
                $text,
                self::DOCUMENT . ' no longer says what happens on detection: ' . $requirement,
            );
        }
    }

    /**
     * The verdicts a reader decides on carry the findings this document records. One that says nobody has looked at the apps' histories
     * hides what was found in them; the dashboard copies its line from the readiness pack.
     */
    public function test_no_verdict_document_loses_the_findings_the_apps_histories_still_hold(): void
    {
        $this->assertStringContainsString('nine pre-existing whole-history findings', $this->contentsOf(document: self::DOCUMENT));

        foreach (['GO_NO_GO_TODAY.md', 'G0_AND_STAGING_READINESS_PACK.md', 'FINAL_COMPLETION_DASHBOARD.md'] as $document) {
            $text = (string) preg_replace('/\s+/', ' ', $this->contentsOf(document: $document));

            $this->assertDoesNotMatchRegularExpression('/histor(?:y|ies) of no repository/i', $text, "{$document} says that no history was ever read");
            $this->assertMatchesRegularExpression(
                '/histor(?:y|ies) of this repository has not been swept.{0,80}two apps.{0,40}scanned once,? on 2026-11-25.{0,30}nine findings/i',
                $text,
                "{$document} no longer says which histories were read and what they still hold",
            );
        }
    }

    public function test_the_action_covers_all_three_repositories(): void
    {
        $text = $this->contentsOf(document: self::DOCUMENT);

        foreach (self::REPOSITORIES as $repository) {
            $this->assertStringContainsString(
                $repository,
                $text,
                'the action on detection has to cover ' . $repository . ' too: a scan in one repository of three leaves the other two with a red check and no instruction',
            );
        }
    }

    public function test_a_reader_of_the_hub_arrives_at_the_action(): void
    {
        $reachable = $this->documentsReachableFromTheHub();

        $this->assertArrayHasKey(
            self::DOCUMENT,
            $reachable,
            'nothing a reader opens links the action on detection, which is the same as not having written it: link it from docs/gcc/README.md',
        );
        $this->assertArrayNotHasKey(
            'NO-SUCH-DOCUMENT-' . __FUNCTION__ . '.md',
            $reachable,
            'the walk reaches a document that is not there, so reaching the action proves nothing',
        );
    }

    public function test_the_scanner_still_does_what_the_document_describes(): void
    {
        $scanner = (string) file_get_contents($this->repositoryRoot() . '/' . self::SCANNER);

        $this->assertStringContainsString(
            'The matched text is not printed on purpose.',
            $scanner,
            self::SCANNER . ' no longer promises to withhold the match, so the document describes a silence the code does not keep',
        );
        $this->assertStringContainsString(
            self::ALLOW_FILE,
            $scanner,
            self::SCANNER . ' no longer points at ' . self::ALLOW_FILE . ', so the document sends a reader to the wrong place for a false alarm',
        );
        $this->assertMatchesRegularExpression(
            '/echo \'leak-guard: \' \. count\(\$findings\)(.|\n)*?return 1;/',
            $scanner,
            self::SCANNER . ' no longer ends a run that found something with a non-zero status, so a finding would leave CI green',
        );
    }

    /**
     * The two apps carry ONE scanner between them, and each still behaves the way this document describes.
     *
     * The recorded evidence of M1-V2 says each app's copy is "byte-identical" to the BACKEND's. It is not, and it was never meant to be:
     * both app copies state in their own header that they are ported, that only the paths and the personal-data rules differ -- a Flutter
     * repository's fixtures are `test/`, `integration_test/` and `assets/language/`, not `tests/*.php` and `resources/lang/`, and its
     * vendored files are lockfiles and generated Dart -- and that the invariant to keep is with THE OTHER APP. That is what is checked
     * here, with the two behaviours this document promises of all three.
     */
    public function test_the_two_apps_carry_one_scanner_and_it_still_refuses_and_stays_silent(): void
    {
        $copies = [
            'lavkooapp' => dirname($this->repositoryRoot()) . '/lavkooapp/.github/scripts/leak-guard.php',
            'lavkooappseller' => dirname($this->repositoryRoot()) . '/lavkooappseller/.github/scripts/leak-guard.php',
        ];

        foreach ($copies as $repository => $path) {
            if (!is_file($path)) {
                $this->markTestSkipped($repository . ' is not checked out beside this repository, so its copy of the scanner cannot be read here');
            }
        }

        foreach ($copies as $repository => $path) {
            $copy = (string) file_get_contents($path);

            $this->assertStringContainsString(
                'The matched text is not printed on purpose.',
                $copy,
                $repository . "'s scanner no longer withholds the match, so this document describes a silence that repository does not keep",
            );
            $this->assertStringContainsString(
                '.github/scripts/leak-guard-allow.json',
                $copy,
                $repository . "'s scanner no longer points at its own allow file, so a false alarm there has nowhere to go",
            );
        }

        $this->assertSame(
            file_get_contents($copies['lavkooapp']),
            file_get_contents($copies['lavkooappseller']),
            'the two apps\' copies of the scanner have drifted apart, so one app now refuses something the other does not; each copy\'s own header says to keep them byte-identical with each other',
        );
    }
}
