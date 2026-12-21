<?php

namespace Tests\Unit\Ci;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\WalksTheDocsHub;

/**
 * The register of deferred risks can be found by following links from the hub, and each of its rows still says what it has to (M1-15).
 *
 * The risks the owner decided not to act on -- tracked credentials, the live application key, the public repositories, unprotected `main`,
 * the CI cost of a private repository -- are only a register if somebody reading the canonical documents arrives at them. For a while it
 * was linked from the owner guide and from a handoff and from nothing a new reader opens, which is the same as not being written down:
 * whoever read the hub, the decisions and the status could finish believing the key material had been dealt with.
 *
 * So reachability is checked the way a reader does it: start at `docs/gcc/README.md` and follow Markdown links to other documents under
 * `docs/gcc`, as far as they go. The register has to be in what that reaches. It is reached twice over today -- straight from the hub's
 * "Read in this order", and through STATUS.md, which the hub names second -- and either disappearing is a failure here rather than a
 * discovery later.
 *
 * The walk is also made to say NO: the same reader, asked for a document nothing links, must not find it. A reachability check that
 * reaches everything proves nothing.
 *
 * It reads files and runs no database, so it sits with the other guards in tests/Unit/Ci rather than in a directory of its own -- a new
 * test directory has to be declared in two CI guards, and this does not need one.
 */
class DeferredRiskRegisterIsReachableTest extends TestCase
{
    use WalksTheDocsHub;

    private const REGISTER = 'DEFERRED_RISKS.md';

    /** The rows the requirement names. A row that is dropped, renamed or added is a change to what the owner decided and is not silent. */
    /**
     * DR-6, DR-7 and DR-8 were added on 2026-12-21 under point 6 of the owner's delegation, which asks that no P0 security row be
     * left open without either a named closure or a dated entry here. They are the rows of the closure map that no code change
     * closes: the integration centre's missing country scope, the two residual halves of the POS sale's money, and the 16 ids no
     * source in these three repositories can describe.
     */
    private const RISKS = ['DR-1', 'DR-2', 'DR-3', 'DR-4', 'DR-5', 'DR-6', 'DR-7', 'DR-8'];

    /**
     * Where each row's "where it is described" pointer leads, and the words that make that text a description of THAT risk.
     *
     * `test_every_pointer_that_names_a_document_leads_to_one_that_is_there` is the weaker half of this and was all there was:
     * it asks whether the file exists. A pointer can name a document that is there and still not describe the risk -- which is
     * exactly what DR-4 did until 2026-11-29, when it pointed at the owner guide's section 7, a section that does not mention
     * branch protection at all, and the register was `[CODED]` for this criterion because nothing read the other end.
     *
     * Two rows point at "plan decision 15" rather than at a file name, and the plan is `SECURITY_RELEASE_PLAN.md`; the phrase is
     * what carries the weight for those, since a pointer to a 500-line plan is only a pointer if the plan says the thing.
     *
     * @var array<string, array{document: string, path: string, says: string}>
     */
    private const POINTER_LEADS_TO = [
        'DR-1' => [
            'document' => 'security-findings.md',
            'path' => 'docs/integrations/security-findings.md',
            'says' => 'SEC-15 — Secrets committed to the repository',
        ],
        'DR-2' => [
            'document' => 'SERVER_PREFLIGHT.md',
            'path' => 'docs/gcc/SERVER_PREFLIGHT.md',
            'says' => 'E. The application key (DR-2, read-only)',
        ],
        'DR-3' => [
            'document' => 'plan',
            'path' => 'docs/gcc/SECURITY_RELEASE_PLAN.md',
            'says' => 'the repository is public today (decision 15)',
        ],
        'DR-4' => [
            'document' => 'BRANCH_PROTECTION.md',
            'path' => 'docs/gcc/BRANCH_PROTECTION.md',
            'says' => 'branch protection',
        ],
        'DR-5' => [
            'document' => 'plan',
            'path' => 'docs/gcc/SECURITY_RELEASE_PLAN.md',
            'says' => 'decision 15',
        ],
        'DR-6' => [
            'document' => 'closure map',
            'path' => 'docs/gcc/audits/2026-11-25-p0-security-id-closure-map.md',
            'says' => 'SEC-E11-17',
        ],
        'DR-7' => [
            'document' => 'closure map',
            'path' => 'docs/gcc/audits/2026-11-25-p0-security-id-closure-map.md',
            'says' => 'SEC-E20-04',
        ],
        'DR-8' => [
            'document' => 'closure map',
            'path' => 'docs/gcc/audits/2026-11-25-p0-security-id-closure-map.md',
            'says' => 'NOT-RECOVERABLE',
        ],
    ];

    public function test_the_register_is_reached_by_following_links_from_the_hub(): void
    {
        $reached = $this->documentsReachableFromTheHub();

        $this->assertArrayHasKey(
            self::REGISTER,
            $reached,
            'nothing a reader opens leads to ' . self::REGISTER . ', so the deferred risks are not recorded where they are read. '
            . 'Reached from the hub: ' . implode(', ', array_keys($reached)),
        );

        $this->assertNotSame(
            '',
            $reached[self::REGISTER],
            'the register is the hub itself, which cannot be: the walk starts there',
        );
    }

    /** The same walk, asked for a document nothing links: a reader who finds everything has not been reading. */
    public function test_the_walk_does_not_reach_a_document_nothing_links(): void
    {
        $reached = $this->documentsReachableFromTheHub();

        $this->assertArrayNotHasKey('NO_DOCUMENT_LINKS_THIS.md', $reached, 'the walk reaches names that are in no link at all');
    }

    public function test_the_hub_links_the_register_itself_and_not_only_through_another_document(): void
    {
        $this->assertContains(
            self::REGISTER,
            $this->linksIn(document: self::HUB),
            'the hub must name the register among the documents a reader opens, not leave it to be found two hops away',
        );
    }

    public function test_every_risk_has_a_decision_a_status_and_where_it_is_described(): void
    {
        $rows = $this->registerRows();

        $this->assertSame(self::RISKS, array_keys($rows), 'the register no longer holds exactly the rows RISKS names');

        foreach ($rows as $id => $cells) {
            $this->assertCount(5, $cells, $id . ' must give the risk, the owner decision, the status and where it is described');

            foreach (['risk', 'decision', 'status', 'where it is described'] as $index => $what) {
                $this->assertNotSame('', trim($cells[$index + 1]), $id . ' has no ' . $what);
            }

            $this->assertMatchesRegularExpression(
                '/\bOpen\b/i',
                $cells[3],
                $id . ' is in a register of risks that are open and not remediated; a row that is closed belongs somewhere else',
            );
        }
    }

    public function test_every_pointer_that_names_a_document_leads_to_one_that_is_there(): void
    {
        $missing = [];

        foreach ($this->registerRows() as $id => $cells) {
            foreach ($this->documentsNamedIn(text: $cells[4] . ' ' . $cells[2]) as $named) {
                if (!is_file($this->repositoryRoot() . '/' . self::DOCS . '/' . $named) && !is_file($this->repositoryRoot() . '/' . $named)) {
                    $missing[] = $id . ' points at ' . $named;
                }
            }
        }

        $this->assertSame([], $missing, "A pointer that leads nowhere is the same as no pointer:\n  " . implode("\n  ", $missing));
    }

    /** The other end of every pointer: the text it leads to has to describe the risk of that row, not merely exist. */
    public function test_every_pointer_leads_to_text_that_describes_its_own_risk(): void
    {
        $rows = $this->registerRows();
        $wrong = [];

        foreach (self::POINTER_LEADS_TO as $id => $pointer) {
            $this->assertArrayHasKey($id, $rows, $id . ' has a declared pointer and no row in the register');

            if (!str_contains($rows[$id][4] . ' ' . $rows[$id][2], $pointer['document'])) {
                $wrong[] = $id . ' no longer points at ' . $pointer['document'] . ': ' . $rows[$id][4];

                continue;
            }

            $path = $this->repositoryRoot() . '/' . $pointer['path'];

            if (!is_file($path)) {
                $wrong[] = $id . ' points at ' . $pointer['path'] . ', which is not in the tree';

                continue;
            }

            if (!str_contains(strtolower((string) file_get_contents($path)), strtolower($pointer['says']))) {
                $wrong[] = $id . ' points at ' . $pointer['path'] . ', which no longer says "' . $pointer['says'] . '"';
            }
        }

        $this->assertSame(
            [],
            $wrong,
            "A pointer that leads to text which does not describe the risk is how DR-4 spent a week pointing at a section about "
            . "something else:\n  " . implode("\n  ", $wrong),
        );
    }

    public function test_the_register_still_refuses_to_let_anything_claim_safety_while_a_risk_is_open(): void
    {
        $text = $this->contentsOf(document: self::REGISTER);

        $this->assertStringContainsString('not remediated', $text, 'the register must say the risks are not remediated');
        $this->assertStringContainsString(
            'claims the system is secure while they stay open',
            $text,
            'the sentence that stops a document or a pull request calling the system secure has gone',
        );
    }

    /**
     * The other half of that sentence: it is TRUE.
     *
     * The case above checks that the register still SAYS no document may claim the system is secure while a risk is open. A register can
     * say that while a document three directories away says the opposite, and then the register is the thing that is wrong. So every
     * Markdown document under `docs/` is read for a claim that the system, the platform, the repositories, the application or the code
     * base IS secure, safe, hardened or protected.
     *
     * **A sentence that FORBIDS the claim contains the claim**, which is why the refusal markers below exist rather than a hand-written
     * list of the three documents that carry the sentence today: the register, the executive assessment and `axis-m` all say "no document
     * or PR claims the system is secure while they stay open", and a list of files would go stale the moment a fourth document quoted it.
     * A match counts as a claim unless the text just before it refuses, forbids or defers it. `test_the_scan_tells_a_claim_from_a_refusal`
     * is the control: the filter is shown to flag a real claim and to leave each refusal shape alone, so "no claims found" cannot be the
     * filter swallowing everything.
     */
    public function test_no_document_claims_the_system_is_secure_while_a_risk_is_open(): void
    {
        $documents = $this->everyDocument();
        $claims = [];

        $this->assertArrayHasKey(
            'docs/gcc/' . self::REGISTER,
            $documents,
            'the walk did not even reach the register whose sentence this case is checking',
        );
        $this->assertGreaterThan(
            300,
            count($documents),
            'the documentation tree held 311 Markdown files when this was written. A walk that reads far fewer has stopped early, and '
            . '"no document claims the system is secure" would then be a statement about the part of the tree it happened to read.',
        );
        $this->assertNotSame(
            [],
            array_filter(array_keys($documents), static fn (string $path): bool => count(explode('/', $path)) > 4),
            'no document deeper than four directories was read, which is exactly what the glob this walk replaced got wrong',
        );

        foreach ($documents as $path => $text) {
            foreach ($this->claimsIn($text) as $line => $claim) {
                $claims[] = $path . ':' . $line . ' says "' . $claim . '"';
            }
        }

        $this->assertSame(
            [],
            $claims,
            'a document claims the system is secure while DR-1 to DR-5 are open, which is the one thing the register says nothing may do. '
            . 'Either the risk was closed -- close its row and say so -- or the sentence has to go.',
        );
    }

    /** The control, because a scan that finds nothing has to be shown capable of finding something. */
    public function test_the_scan_tells_a_claim_from_a_refusal(): void
    {
        $this->assertSame(
            ['the system is secure'],
            array_values($this->claimsIn('After this stage the system is secure and the keys have been replaced.')),
            'a plain claim must be flagged',
        );
        $this->assertSame(
            ['the repositories are hardened'],
            array_values($this->claimsIn('We can report that the repositories are hardened.')),
            'the other subjects and the other adjectives count too',
        );

        foreach ([
            'no document or pull request claims the system is secure while they stay open',
            'nothing here may claim the system is safe',
            'this does not mean the platform is secure',
            'not until the application is hardened does this change',
        ] as $refusal) {
            $this->assertSame([], $this->claimsIn($refusal), 'a sentence that refuses the claim is not the claim: ' . $refusal);
        }
    }

    /**
     * Every Markdown document of the documentation tree, by path. Not only `docs/gcc`: the register's sentence is about every document.
     *
     * **It walks rather than globs, and that was a correction.** The first version used a braced `glob` with four directory levels
     * written into the pattern. It read 288 of the 311 Markdown files in this tree: the 23 at the fifth level went unread, and the scan
     * was green over a corpus it had quietly truncated. The case that uses this asserts the reach for that reason -- a scan that finds no
     * claims has to be shown to have looked everywhere before that means anything.
     *
     * @return array<string, string>
     */
    private function everyDocument(): array
    {
        $documents = [];

        $walk = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->repositoryRoot() . '/docs', FilesystemIterator::SKIP_DOTS),
        );

        foreach ($walk as $entry) {
            if (!$entry->isFile() || $entry->getExtension() !== 'md') {
                continue;
            }

            $documents[ltrim(str_replace($this->repositoryRoot(), '', $entry->getPathname()), '/')] = (string) file_get_contents($entry->getPathname());
        }

        ksort($documents);

        return $documents;
    }

    /**
     * The claims in one text, by line number. A match whose preceding words refuse, forbid or defer it is not a claim.
     *
     * @return array<int, string>
     */
    private function claimsIn(string $text): array
    {
        $subject = '(?:the\s+)?(?:system|platform|repositor(?:y|ies)|application|code\s?base)';
        $state = '(?:secure|safe|hardened|protected)';
        $refuses = '/\b(?:no|not|never|nothing|cannot|can\'t|without|unless|until|claims?|claiming|may\s+claim|believe|believing|assume)\b/i';
        $claims = [];

        foreach (explode("\n", $text) as $index => $line) {
            if (preg_match_all('/' . $subject . '\s+(?:is|are)\s+(?:now\s+)?' . $state . '\b/i', $line, $found, PREG_OFFSET_CAPTURE) < 1) {
                continue;
            }

            foreach ($found[0] as $match) {
                if (preg_match($refuses, substr($line, max(0, $match[1] - 90), min(90, $match[1])) ) === 1) {
                    continue;
                }

                $claims[$index + 1] = trim((string) $match[0]);
            }
        }

        return $claims;
    }

    /**
     * The rows of the register's table, by risk id.
     *
     * @return array<string, list<string>>
     */
    private function registerRows(): array
    {
        $rows = [];

        foreach (explode("\n", $this->contentsOf(document: self::REGISTER)) as $line) {
            if (preg_match('/^\|\s*(DR-\d+)\s*\|/', $line, $match) !== 1) {
                continue;
            }

            $cells = array_map('trim', explode('|', trim($line, "| \t")));
            $rows[$match[1]] = array_values($cells);
        }

        $this->assertNotEmpty($rows, 'no DR row was read out of the register, so everything below means nothing');

        return $rows;
    }
}
