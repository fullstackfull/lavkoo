<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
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
    private const RISKS = ['DR-1', 'DR-2', 'DR-3', 'DR-4', 'DR-5'];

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

        $this->assertSame(self::RISKS, array_keys($rows), 'the register no longer holds exactly the five rows the requirement names');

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
