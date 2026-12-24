<?php

namespace Tests\Unit\Ci;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\ReadsTheP0ClosureMap;
use Tests\Support\WalksTheDocsHub;

/**
 * The register of deferred risks can be found by following links from the hub, and each of its rows still says what it has to (M1-15).
 *
 * The risks nobody has repaired -- tracked credentials, the live application key, the public repositories, unprotected `main`, and the
 * P0 security ids no change closes -- are only a register if somebody reading the canonical documents arrives at them. For a while it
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
 * What a row has to say is WHO decided WHAT, and WHEN (M1-V1, "the owner's accepted risks are recorded as accepted"). The register's
 * header called every row a risk "the owner has decided not to act on", while one row said "Not decided", one had been deferred under his
 * delegation, one cannot be described at all, and one was closed. So the rows stand in three tables, each row opens its status with one
 * word, a decided row carries its date, and the P0 ids the closure map does not close are exactly the ids the rows name. A risk that left
 * under a condition leaves the condition behind, as a step somebody has to take.
 *
 * It reads files and runs no database, so it sits with the other guards in tests/Unit/Ci rather than in a directory of its own -- a new
 * test directory has to be declared in two CI guards, and this does not need one.
 */
class DeferredRiskRegisterIsReachableTest extends TestCase
{
    use ReadsTheP0ClosureMap;
    use WalksTheDocsHub;

    private const REGISTER = 'DEFERRED_RISKS.md';

    private const ASSESSMENT = 'EXECUTIVE_ASSESSMENT.md';

    private const GO_NO_GO = 'GO_NO_GO_TODAY.md';

    private const SWITCH_OF_THE_SCOPES = 'GCC_STAFF_COUNTRY_SCOPES';

    private const A_RANGE_OF_ROWS = '/\bDR-\d+\s*(?:to|through|–|—|\.{2,3}|…)\s*DR-\d+\b/u';

    /**
     * The rows, by the table each stands in. A row that is dropped, added or moved to another table is a change to what somebody decided,
     * and it is not silent.
     *
     * DR-7 and DR-8 were added on 2026-12-21 under point 6 of the owner's delegation, which asks that no P0 security row be left open
     * without either a named closure or a dated entry here. DR-6 was added with them and is not in this list any more:
     * {@see self::LEFT_THE_REGISTER}.
     */
    private const RISKS_BY_WHO_DECIDED = [
        'Decided by the owner himself' => ['DR-1', 'DR-2', 'DR-3', 'DR-4', 'DR-5'],
        'Deferred under the owner\'s delegation' => ['DR-9'],
        'Not decided, or not knowable' => ['DR-8'],
    ];

    /** The words a row of the first two tables may open its status with: each is a decision, so each needs a date. */
    private const WORDS_OF_A_DECISION = ['Accepted', 'Deferred', 'Approved'];

    /** The words a row of the third table may open its status with. "Closed" is in neither list: a closed row leaves the register. */
    private const WORDS_OF_NO_DECISION = ['Not decided', 'Unknowable'];

    /**
     * The rows that left the register, and the SEC id the closure map now records as closed with a test.
     *
     * DR-6 deferred the integration centre's missing country scope on a reading of the wrong rule set; PR 219 and PR 228 had put the scope
     * on `main`. DR-7 deferred the wallet of a till, which PR 249 repaired. Neither number is used again, so that a sentence written while
     * it stood here cannot come to mean another risk.
     */
    private const LEFT_THE_REGISTER = ['DR-6' => 'SEC-E11-17', 'DR-7' => 'SEC-E20-04'];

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
        'DR-8' => [
            'document' => 'closure map',
            'path' => self::CLOSURE_MAP,
            'says' => 'NOT-RECOVERABLE',
        ],
        'DR-9' => [
            'document' => 'DECISIONS.md',
            'path' => 'docs/gcc/DECISIONS.md',
            'says' => 'Paradox and Akandit, are still addressed without encryption',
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

        $this->assertSame(
            array_merge(...array_values(self::RISKS_BY_WHO_DECIDED)),
            array_keys($rows),
            'the register no longer holds exactly the rows RISKS_BY_WHO_DECIDED names',
        );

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

    public function test_every_row_stands_in_the_table_that_says_who_decided_it(): void
    {
        $tables = array_keys(self::RISKS_BY_WHO_DECIDED);

        $this->assertSame(
            array_values(self::RISKS_BY_WHO_DECIDED),
            array_values($this->rowsUnderEachHeading(headings: $tables)),
            'a row has moved to a table that says somebody else decided it. The tables, in order: ' . implode(' / ', $tables),
        );

        foreach ($this->registerRows() as $id => $cells) {
            $theOwnerHimself = in_array($id, self::RISKS_BY_WHO_DECIDED[$tables[0]], true);
            $underTheDelegation = in_array($id, self::RISKS_BY_WHO_DECIDED[$tables[1]], true);

            $this->assertSame(
                $theOwnerHimself,
                preg_match('/^20\d\d-\d\d-\d\d, the owner\b/', $cells[2]) === 1,
                $id . ' must open its decision with the date and "the owner" exactly when he answered it in his own words: ' . $cells[2],
            );
            $this->assertSame(
                $underTheDelegation,
                preg_match('/^20\d\d-\d\d-\d\d, under the delegation\b/', $cells[2]) === 1,
                $id . ' must open its decision with the date and "under the delegation" exactly when the delegation answered it: ' . $cells[2],
            );
        }
    }

    /**
     * One word at the head of a status, out of a list that has no "closed" in it, and a date beside every word that is a decision.
     *
     * The first half is what makes "recorded as accepted" readable at all: a status that says "Deferred. Open" in one row and "Open" in the
     * next leaves a reader to work out which of them somebody decided.
     */
    public function test_every_status_opens_with_one_word_and_a_decision_carries_its_date(): void
    {
        foreach ($this->registerRows() as $id => $cells) {
            $found = preg_match('/^\*\*([^*.]+)\.\*\* Open\b/', $cells[3], $status);

            $this->assertSame(1, $found, $id . ' must open its status with one word in bold and then say Open: ' . $cells[3]);

            $undecided = in_array($id, self::RISKS_BY_WHO_DECIDED['Not decided, or not knowable'], true);
            $this->assertContains(
                $status[1],
                $undecided ? self::WORDS_OF_NO_DECISION : self::WORDS_OF_A_DECISION,
                $id . ' carries a word its table does not allow. A closed risk has no word here: it leaves the register.',
            );
        }
    }

    /**
     * The register and the closure map hold the same open ids, both ways.
     *
     * One way is what the owner's delegation asked: no P0 id is left open without a closure or an entry here. The other way is what went
     * wrong with DR-6: an entry kept a closed id open, and a person deciding whether to launch reads this page.
     */
    public function test_the_p0_ids_the_rows_name_are_exactly_the_ones_the_closure_map_does_not_close(): void
    {
        $open = array_keys(array_filter(
            $this->closureMapStates(),
            static fn (string $state): bool => $state !== self::CLOSED_WITH_TEST,
        ));
        sort($open);

        $named = [];
        foreach ($this->registerRows() as $cells) {
            preg_match_all('/SEC-E\d+-\d+/', $cells[1], $ids);
            $named = array_merge($named, $ids[0]);
        }
        sort($named);

        $this->assertNotSame([], $open, 'the closure map closes every id, so this case compares nothing and the register needs re-reading');
        $this->assertSame(
            $open,
            $named,
            'the ids named in the "Risk" cells and the ids the closure map does not close are different lists. An id only the map holds has '
            . 'neither a closure nor an entry; an id only the register holds is closed and is still being deferred.',
        );
    }

    public function test_a_row_that_left_the_register_is_closed_where_the_register_says_it_went(): void
    {
        $register = $this->contentsOf(document: self::REGISTER);
        $states = $this->closureMapStates();

        foreach (self::LEFT_THE_REGISTER as $risk => $securityId) {
            $this->assertArrayNotHasKey($risk, $this->registerRows(), $risk . ' left the register and its number is in use again');
            $this->assertSame(
                self::CLOSED_WITH_TEST,
                $states[$securityId] ?? null,
                $securityId . ' is not closed in the map any more, so ' . $risk . ' has nowhere to have gone: the risk needs an entry again',
            );
            $this->assertMatchesRegularExpression(
                '/^- \*\*' . $risk . '\*\* \(' . $securityId . '\b.*closure map/m',
                $register,
                'the register no longer says where ' . $risk . ' went, so whoever follows an older reference finds nothing',
            );
        }
    }

    /**
     * SEC-E11-17 is conditional: it becomes a P0 when a second country is activated before the scopes are applied. The code that closed it
     * ships switched off, so the person who opens that country has to meet the step here, and in the document that says what may be opened.
     */
    public function test_the_condition_of_the_risk_that_left_is_a_step_before_a_second_country_opens(): void
    {
        $this->assertStringContainsString(
            "env('" . self::SWITCH_OF_THE_SCOPES . "', false)",
            (string) file_get_contents(dirname(__DIR__, 3) . '/config/gcc.php'),
            'the switch no longer ships off, so what the two documents say below is not true any more',
        );

        foreach ([self::REGISTER => "\n", self::GO_NO_GO => "\n\n"] as $document => $betweenItsParagraphs) {
            $about = preg_grep('/\bSEC-E11-17\b/', explode($betweenItsParagraphs, $this->contentsOf(document: $document)));
            $step = (string) preg_replace('/\s+/', ' ', implode(' ', $about));

            $said = [
                'ship off (`' . self::SWITCH_OF_THE_SCOPES . '`)',
                'Before a second',
                'opens, a person assigns each employee',
                'switches the scopes on',
            ];

            foreach ($said as $words) {
                $this->assertStringContainsString(
                    $words,
                    $step,
                    $document . ' speaks of SEC-E11-17 without the step that keeps it closed when a second market opens',
                );
            }
        }
    }

    /** The summary a person reads instead of the tables: it has to account for every row of them, and claim no acceptance none records. */
    public function test_the_one_line_that_says_who_decided_what_accounts_for_every_row(): void
    {
        $this->assertSame(
            1,
            preg_match('/^\*\*Who decided what, in one line: (.+)\*\*$/m', $this->contentsOf(document: self::REGISTER), $line),
            'the register no longer says in one line who decided what',
        );

        $rows = $this->registerRows();
        preg_match_all('/\bDR-\d+\b/', $line[1], $named);
        $accounted = $named[0];
        $held = array_keys($rows);
        sort($accounted);
        sort($held);

        $this->assertSame($held, $accounted, 'the one line names different rows than the tables hold: ' . $line[1]);
        $this->assertSame(
            [],
            array_filter($rows, static fn (array $cells): bool => str_starts_with($cells[3], '**Accepted.')),
            'a risk has been accepted, and the one line still says that none is. Say which, by whom and on what date.',
        );
        $this->assertStringContainsString('No risk here is accepted as safe', $line[1]);
    }

    /** The assessment is what a person reads instead of the register, so it names the rows the register holds: no more and no fewer. */
    public function test_the_executive_assessment_names_the_rows_the_register_holds(): void
    {
        $this->assertSame(
            1,
            preg_match('/^\*\*VERIFIED\.\*\* \[`DEFERRED_RISKS\.md`\].*?(?=\n\n)/ms', $this->contentsOf(document: self::ASSESSMENT), $paragraph),
            self::ASSESSMENT . ' no longer has a paragraph that says what the register holds',
        );
        preg_match_all('/\bDR-\d+\b/', $paragraph[0], $named);
        $described = array_unique($named[0]);
        $held = array_keys($this->registerRows());
        sort($described);
        sort($held);

        $this->assertSame($held, $described, self::ASSESSMENT . ' names other rows than the register holds: ' . $paragraph[0]);
    }

    /**
     * "DR-1 to DR-5" was said of the register in seven documents for as long as it held more, and a range goes wrong again as soon as a
     * number in the middle of it leaves. The dated records under `audits/` and `handoffs/` say what was true on their day and are not read.
     */
    public function test_no_document_of_the_hub_gives_the_rows_as_a_range(): void
    {
        $documents = glob($this->repositoryRoot() . '/' . self::DOCS . '/*.md') ?: [];
        $ranges = [];

        $this->assertContains($this->repositoryRoot() . '/' . self::DOCS . '/' . self::HUB, $documents, 'the hub itself was not read');

        foreach ($documents as $path) {
            foreach (explode("\n", (string) file_get_contents($path)) as $index => $line) {
                if (preg_match(self::A_RANGE_OF_ROWS, $line, $range) === 1) {
                    $ranges[] = basename($path) . ':' . ($index + 1) . ' says "' . $range[0] . '"';
                }
            }
        }

        $this->assertSame([], $ranges, 'say what the rows are, or who decided them, and link the register for the list');
        $this->assertSame(1, preg_match(self::A_RANGE_OF_ROWS, 'the deferred risks DR-1 to DR-5 are open'), 'the pattern finds no range at all');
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
            'a document claims the system is secure while the risks of the register are open, which is the one thing it says nothing may do. '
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
     * The ids of the rows under each of these headings, in the order they stand.
     *
     * @param list<string> $headings the words a heading has to hold
     * @return array<string, list<string>>
     */
    private function rowsUnderEachHeading(array $headings): array
    {
        $rows = array_fill_keys($headings, []);
        $under = null;

        foreach (explode("\n", $this->contentsOf(document: self::REGISTER)) as $line) {
            if (str_starts_with($line, '## ')) {
                $under = array_values(array_filter($headings, static fn (string $heading): bool => str_contains($line, $heading)))[0] ?? null;
            }
            if ($under !== null && preg_match('/^\|\s*(DR-\d+)\s*\|/', $line, $row) === 1) {
                $rows[$under][] = $row[1];
            }
        }

        return $rows;
    }

    /**
     * The rows of the register's tables, by risk id.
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
