<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\ReadsTheDiscoveryReports;

/**
 * The four maps the programme designs against -- dependency, ownership, reuse, impact -- still carry what is cited of them, and the
 * backend files they point at are still in the merged tree (M3-02, M3-03, M3-04, M3-16).
 *
 * Reports 02, 03, 04 and 08 are the drawings every later phase is laid out on: which tier talks to which, who owns each table, what may
 * be preserved and what must be extended, and what each change costs the web, the panels, both apps and the API contract. Nine criteria
 * of the axis claim properties of them and not one was asserted.
 *
 * **The third criterion of M3-02 was measured wrong and this test is the correction.** It read "the map is still true of the merged
 * code (git diff --stat 7f42777 origin/main: 7 files, all docs or CLAUDE.md)". Re-measured on 2026-11-30 that diff is **2,026 files and
 * 309,575 insertions**: `main` has since absorbed `gcc/development`, so a file count was never the right instrument and is now a plainly
 * false one. What CAN be checked, and is what the criterion was reaching for, is that every backend file the edge table cites is still
 * in the tree and still long enough to hold the line cited of it. Fifteen of the twenty-two edges cite a `lavkoo` file; all fifteen
 * resolve today. The other seven cite an annex or another section of the same report, and the two Flutter repositories cannot be
 * resolved from here at all -- `AuditCitationsResolveTest` checks those against the SHA they were read at, which is the honest check
 * for a repository this one does not contain.
 *
 * What this does NOT check: whether a drawing is RIGHT. A test can see that the file an edge rests on still exists; it cannot see that
 * the edge is still how the tiers talk. That distinction is why the criterion wording is corrected rather than widened.
 *
 * Teeth, each confirmed red before this was committed: one edge's `lavkoo:` citation pointed at a renamed file; the VERIFIED tag struck
 * from an edge; one of the seventeen subsystem sections of report 04 deleted; a classification cell set to a sixth word; the
 * do-not-touch list of report 04 section 5 emptied; `country_id` proposed in report 03 section 4.3.
 */
class TheDiscoveryMatricesStillResolveAgainstTheMergedTreeTest extends TestCase
{
    use ReadsTheDiscoveryReports;

    private const DEPENDENCY_MAP = '02-cross-repo-architecture-api-contracts.md';

    private const OWNERSHIP_MATRIX = '03-data-ownership-isolation-matrix.md';

    private const REUSE_MATRIX = '04-preserve-extend-refactor-new-matrix.md';

    private const IMPACT_MATRIX = '08-web-customer-seller-impact-matrix.md';

    /**
     * The tiers of the chain the requirement names, by the node id the mermaid graph of section 5.1 gives each: the customer app, the
     * seller app, the storefront web, API v1/v2, API v3, inbound webhooks, the queue, the scheduler and the database.
     */
    private const TIERS = ['CA', 'SA', 'WEB', 'API1', 'API3', 'WH', 'Q', 'SCH', 'DB'];

    /** The external services the same chain ends at: fulfillment providers, gateways, marketplaces, Odoo, push, mail and SMS. */
    private const EXTERNAL_SERVICES = ['FUL', 'PAY', 'MKT', 'ODO', 'FCM', 'MAIL', 'SMS'];

    private const EDGES = 21;

    /** The lavkoo citations of the edge table, counted on 2026-11-30 against the merged tree. */
    private const RESOLVING_BACKEND_CITATIONS = 15;

    private const STATES = ['VERIFIED', 'INFERRED', 'UNKNOWN'];

    /** The five classes of report 04. `REUSE_CLASSIFICATION.md` maps them onto the requirement's six; this is the report's own key. */
    private const CLASSES = ['Preserve', 'Extend', 'Refactor', 'New', 'Dependent-On-PR'];

    /**
     * The one row of the reuse matrix whose class cell is not one of the five: the Syrian delivery legacy inside checkout, whose class
     * reads `قرار مالك` -- an owner decision. That is honest of the report (its recommendation column says the row is documented and
     * its fate settled, not extended) and it is the sixth class of the requirement under another name, which is why it is declared
     * here with the row it belongs to rather than passed by a looser pattern. A SECOND such row fails this test, because "the owner
     * decides" is a sentence anything can be given.
     */
    private const DEFERRED_TO_THE_OWNER = ['Delivery Syria' => 'قرار مالك'];

    private const SUBSYSTEMS = 17;

    /**
     * The census of the reuse matrix, which is what axis-m:946 ("Every existing feature carries a class") states of it and what nothing
     * held until round 25-T. The row's own figures -- 252 components, 215 carrying a bare class, 36 a class with a qualifier, one
     * deferred -- were re-counted on 2026-12-18 by this test's own reading of the document and came out identical, so they are written
     * here as counts rather than as a floor. A FLOOR CANNOT SEE A DELETION: the case below asked only for more than 150 components, so
     * a hundred rows could have been removed from a dated audit report and it would still have passed.
     */
    private const COMPONENTS = 252;

    private const COMPONENTS_WITH_A_BARE_CLASS = 215;

    /** `Refactor (محدود)`, `Preserve ثم Extend`: the class is the first word and the rest narrows it or says what comes after. */
    private const COMPONENTS_WITH_A_QUALIFIED_CLASS = 36;

    /** How the 252 fall by leading class, which is what a phase plan reads off the matrix. */
    private const COMPONENTS_BY_CLASS = ['Preserve' => 88, 'Extend' => 80, 'Refactor' => 52, 'New' => 21, 'Dependent-On-PR' => 10];

    /** The ownership matrix's eight groups, plus the roll-up that has to agree with them. */
    private const OWNERSHIP_GROUPS = ['3.1', '3.2', '3.3', '3.4', '3.5', '3.6', '3.7'];

    /** The id columns the requirement asks the report to disentangle. */
    private const OWNERSHIP_COLUMNS = ['shop_id', 'seller_id', 'customer_id', 'seller_is', 'added_by', 'admin_id'];

    /** The mechanisms a store context has to be carried by, and whose state section 5 gives one row each. */
    private const CONTEXT_MECHANISMS = ['Web', 'Session', 'API', 'queue', 'webhook', 'cache', 'search', 'المجدول'];

    /** The surfaces the impact matrix has to price, as its own column headings spell them. */
    private const IMPACT_SURFACES = ['الويب', 'لوحة الإدارة', 'لوحة البائع', 'تطبيق العميل', 'تطبيق البائع', 'عقد الـ API'];

    public function test_the_dependency_map_draws_every_tier_of_the_chain(): void
    {
        $diagram = $this->reportSection(self::DEPENDENCY_MAP, '5.1');
        $this->assertNotNull($diagram, 'Section 5.1 of ' . self::DEPENDENCY_MAP . ' is gone.');

        $this->assertStringContainsString(
            'flowchart LR',
            $diagram,
            'Section 5.1 is the drawing itself; without the mermaid graph the section is a caption.',
        );

        $undrawn = [];
        $unconnected = [];

        foreach ([...self::TIERS, ...self::EXTERNAL_SERVICES] as $node) {
            if (preg_match('/^\s*' . $node . '[\[(]/mu', $diagram) !== 1) {
                $undrawn[] = $node;
                continue;
            }
            if (preg_match('/(^|\s|>)' . $node . '\s*(-->|$)|-->[^\n]*\s' . $node . '\s*$/mu', $diagram) !== 1) {
                $unconnected[] = $node;
            }
        }

        $this->assertSame(
            [],
            $undrawn,
            'The chain the requirement names runs from the web and both apps through the APIs, the queue, the scheduler and the '
            . 'database to the external services. These nodes are no longer declared: ' . implode(', ', $undrawn),
        );

        $this->assertSame(
            [],
            $unconnected,
            'A node drawn and joined to nothing is a hole in the map, not a tier: ' . implode(', ', $unconnected),
        );
    }

    public function test_every_edge_carries_a_state_and_evidence(): void
    {
        $edges = $this->edges();

        $this->assertCount(
            self::EDGES,
            $edges,
            'The edge table had ' . self::EDGES . ' edges and now has ' . count($edges) . '. An edge that was removed is a path '
            . 'between two tiers that the design no longer accounts for.',
        );

        $silent = [];
        foreach ($edges as $edge) {
            if (preg_match('/\b(' . implode('|', self::STATES) . ')\b/u', $edge['state']) !== 1) {
                $silent[] = $edge['name'] . ': no ' . implode(' / ', self::STATES);
            }

            $citesAFile = preg_match('/`(lavkoo|lavkooapp|lavkooappseller):[^`]+:\d+/u', $edge['evidence']) === 1;
            $citesASection = preg_match('/(§|E\d\d|SEC-)/u', $edge['evidence']) === 1;

            if (!$citesAFile && !$citesASection) {
                $silent[] = $edge['name'] . ': no file and no annex';
            }
        }

        $this->assertSame([], $silent, "Edges of section 5.2 that cannot be followed:\n  " . implode("\n  ", $silent));
    }

    /**
     * The corrected form of "the map is still true of the merged code": not a count of changed files, but every backend file the map
     * rests on, resolved against the tree this branch is cut from.
     */
    public function test_every_backend_file_the_edge_table_cites_is_still_in_the_merged_tree(): void
    {
        $broken = [];
        $resolved = 0;

        foreach ($this->edges() as $edge) {
            preg_match_all('/`lavkoo:([^`:]+):(\d+)(?:-(\d+))?`/u', $edge['evidence'], $citations, PREG_SET_ORDER);

            foreach ($citations as $citation) {
                $path = dirname(__DIR__, 3) . '/' . $citation[1];
                $lastLine = (int) ($citation[3] !== '' ? $citation[3] : $citation[2]);

                if (!is_file($path)) {
                    $broken[] = $edge['name'] . ': ' . $citation[1] . ' is in no tree';
                    continue;
                }

                $lines = count((array) file($path));
                if ($lastLine > $lines) {
                    $broken[] = $edge['name'] . ': ' . $citation[1] . ':' . $lastLine . " is past the end ({$lines} lines)";
                    continue;
                }

                $resolved++;
            }
        }

        $this->assertSame(
            [],
            $broken,
            "These edges rest on a backend file that has moved or shrunk since the map was drawn:\n  " . implode("\n  ", $broken),
        );

        $this->assertSame(
            self::RESOLVING_BACKEND_CITATIONS,
            $resolved,
            'The edge table cited ' . self::RESOLVING_BACKEND_CITATIONS . ' lavkoo files and now cites ' . $resolved
            . '. A map whose citations were deleted resolves perfectly and says nothing.',
        );
    }

    public function test_every_table_group_of_the_ownership_matrix_names_an_owner_and_a_scope(): void
    {
        $concepts = $this->reportSection(self::OWNERSHIP_MATRIX, '1.');
        $this->assertNotNull($concepts, 'Section 1 of ' . self::OWNERSHIP_MATRIX . ' defines the concepts the matrix is keyed on.');
        $this->assertGreaterThan(2000, mb_strlen(trim($concepts)), 'Section 1 of ' . self::OWNERSHIP_MATRIX . ' says almost nothing.');

        $thin = [];
        $tables = 0;
        foreach (self::OWNERSHIP_GROUPS as $group) {
            $body = $this->reportSection(self::OWNERSHIP_MATRIX, $group);

            if ($body === null) {
                $thin[] = "section {$group} is gone";
                continue;
            }

            $rows = $this->tableRows($body);
            if (count($rows) < 4) {
                $thin[] = "section {$group}: " . count($rows) . ' rows';
                continue;
            }
            $tables += count($rows);

            foreach ($rows as $row) {
                if (count($row) < 6 || trim($row[1]) === '' || trim($row[2]) === '') {
                    $thin[] = "section {$group}: " . trim($row[0]) . ' names no owner or no GCC class';
                }
            }
        }

        $this->assertSame([], $thin, "The source-of-truth matrix of " . self::OWNERSHIP_MATRIX . ":\n  " . implode("\n  ", $thin));

        $this->assertGreaterThanOrEqual(
            60,
            $tables,
            'The matrix classified far more than ' . $tables . ' tables; this many rows means the matrix was gutted, not corrected.',
        );

        $this->assertNotNull(
            $this->reportSection(self::OWNERSHIP_MATRIX, '3.8'),
            'Section 3.8 is the roll-up of the whole matrix and is what report 01 and the phase plans quote.',
        );
    }

    public function test_the_id_columns_are_given_their_conflicting_meanings(): void
    {
        $meanings = $this->reportSection(self::OWNERSHIP_MATRIX, '2.1');
        $this->assertNotNull($meanings, 'Section 2.1 of ' . self::OWNERSHIP_MATRIX . ' is the table of what each id column means.');

        $unexplained = [];
        foreach (self::OWNERSHIP_COLUMNS as $column) {
            if (!str_contains($meanings, $column)) {
                $unexplained[] = $column;
            }
        }

        $this->assertSame(
            [],
            $unexplained,
            'These ownership columns no longer have their actual meaning written down, and every one of them means different things '
            . 'in different tables: ' . implode(', ', $unexplained),
        );

        $this->assertNotNull(
            $this->reportSection(self::OWNERSHIP_MATRIX, '2.2'),
            'Section 2.2 is the internal shop (the admin acting as a seller), which is the encoding every ownership read trips over.',
        );

        $why = $this->reportSection(self::OWNERSHIP_MATRIX, '2.3');
        $this->assertNotNull($why, 'Section 2.3 says why none of these columns may be reused as a country key.');
        $this->assertGreaterThan(
            800,
            mb_strlen(trim($why)),
            'Section 2.3 is the argument that stops the cheapest wrong design in this programme; it cannot be a sentence.',
        );
    }

    public function test_every_entry_point_has_an_isolation_state(): void
    {
        $transitions = $this->reportSection(self::OWNERSHIP_MATRIX, '5.');
        $this->assertNotNull($transitions, 'Section 5 of ' . self::OWNERSHIP_MATRIX . ' is the context-transition matrix.');

        $absent = [];
        foreach (self::CONTEXT_MECHANISMS as $mechanism) {
            if (!str_contains($transitions, $mechanism)) {
                $absent[] = $mechanism;
            }
        }

        $this->assertSame(
            [],
            $absent,
            'A mechanism with no row is a mechanism nobody decided whether the context is carried by: ' . implode(', ', $absent),
        );

        $silent = [];
        foreach ($this->tableRows($transitions) as $row) {
            if (count($row) < 5) {
                $silent[] = trim($row[0]) . ': fewer columns than mechanism, state, gap, evidence, tag';
                continue;
            }
            if (trim($row[2]) === '') {
                $silent[] = trim($row[0]) . ': no gap against GCC';
            }
            if (preg_match('/\b(' . implode('|', self::STATES) . ')\b/u', $row[4]) !== 1) {
                $silent[] = trim($row[0]) . ': no ' . implode(' / ', self::STATES);
            }
        }

        $this->assertSame([], $silent, "Rows of the context-transition matrix:\n  " . implode("\n  ", $silent));
    }

    public function test_no_blanket_country_id_is_proposed(): void
    {
        $untouched = $this->reportSection(self::OWNERSHIP_MATRIX, '4.3');
        $this->assertNotNull($untouched, 'Section 4.3 of ' . self::OWNERSHIP_MATRIX . ' is what the report refuses to propose.');

        $this->assertMatchesRegularExpression(
            '/لا\s+`country_id`/u',
            $untouched,
            'Section 4.3 must still refuse a `country_id` on every table. That refusal is the reason the storefront marker is one '
            . 'defaulted column and not a key sprayed over 155 tables.',
        );

        $this->assertMatchesRegularExpression(
            '/`storefronts`|`legal_entities`/u',
            $untouched,
            'Refusing a blanket country key is only half of it; the section has to say the country is derived through the storefront '
            . 'or the legal entity instead.',
        );
    }

    public function test_every_subsystem_of_the_reuse_matrix_is_classified(): void
    {
        $missing = [];
        $unclassified = [];
        $components = 0;
        $deferred = 0;
        $bare = 0;
        $qualified = 0;
        $byClass = array_fill_keys(self::CLASSES, 0);

        for ($subsystem = 1; $subsystem <= self::SUBSYSTEMS; $subsystem++) {
            $body = $this->reportSection(self::REUSE_MATRIX, '3.' . $subsystem);

            if ($body === null) {
                $missing[] = '3.' . $subsystem;
                continue;
            }

            foreach ($this->tableRows($body) as $row) {
                $components++;
                $component = trim($row[0]);
                $class = trim($row[1] ?? '');

                if ((self::DEFERRED_TO_THE_OWNER[$component] ?? null) === $class) {
                    $deferred++;
                    continue;
                }
                if (!in_array($this->classWord($class), self::CLASSES, true)) {
                    $unclassified[] = '3.' . $subsystem . ': ' . $component . ' => "' . $class . '"';
                    continue;
                }

                $byClass[$this->classWord($class)]++;
                $class === $this->classWord($class) ? $bare++ : $qualified++;
            }
        }

        $this->assertSame([], $missing, 'These subsystem sections of ' . self::REUSE_MATRIX . ' are gone: ' . implode(', ', $missing));

        $this->assertSame(
            [],
            $unclassified,
            'Every component is Preserve, Extend, Refactor, New or Dependent-On-PR. A sixth word is a classification nobody agreed '
            . "and no phase plan knows how to read:\n  " . implode("\n  ", $unclassified),
        );

        $this->assertSame(
            self::COMPONENTS,
            $components,
            'The reuse matrix classifies ' . self::COMPONENTS . ' components across its seventeen subsystems, and it is a dated audit '
            . 'report that is not rewritten. ' . $components . ' means rows were added or removed, and axis-m:946 states the old count.',
        );

        $this->assertSame(
            [self::COMPONENTS_WITH_A_BARE_CLASS, self::COMPONENTS_WITH_A_QUALIFIED_CLASS, 1],
            [$bare, $qualified, $deferred],
            'The census axis-m:946 states of the matrix: ' . self::COMPONENTS_WITH_A_BARE_CLASS . ' bare classes, '
            . self::COMPONENTS_WITH_A_QUALIFIED_CLASS . ' qualified, and exactly one row deferred to the owner. Read now: '
            . $bare . ', ' . $qualified . ', ' . $deferred . '.',
        );

        $this->assertSame(
            self::COMPONENTS_BY_CLASS,
            array_filter($byClass),
            'How the matrix falls by leading class is what a phase plan reads off it, and axis-m:946 states these figures.',
        );
    }

    public function test_the_reuse_matrix_states_its_base_and_keeps_its_do_not_touch_list(): void
    {
        $document = $this->discoveryReport(self::REUSE_MATRIX);

        $this->assertStringContainsString(
            'lavkoo@7f42777',
            mb_substr($document, 0, (int) mb_strpos($document, "\n## ")),
            'A classification of a subsystem is a reading of a tree, and the header is where ' . self::REUSE_MATRIX . ' names it.',
        );

        $doNotTouch = $this->reportSection(self::REUSE_MATRIX, '5.');
        $this->assertNotNull($doNotTouch, 'Section 5 of ' . self::REUSE_MATRIX . ' is the do-not-touch list.');

        $entries = preg_match_all('/^- \*\*/mu', $doNotTouch);

        $this->assertGreaterThanOrEqual(
            10,
            $entries,
            'The do-not-touch list carries ' . $entries . ' entries. It is the list the charter rests on when it forbids one-shot '
            . 'rewrites, and a short list reads as permission.',
        );

        $named = preg_match_all('/`[^`]+`/u', $doNotTouch);

        $this->assertGreaterThanOrEqual(
            40,
            $named,
            'The entries name ' . $named . ' things in backticks. A do-not-touch list has to name the columns, routes and services it '
            . 'protects, not the categories they fall in; 22 entries naming 57 were there when this was written.',
        );
    }

    public function test_the_impact_matrix_prices_every_surface(): void
    {
        $matrix = $this->reportSection(self::IMPACT_MATRIX, '2.');
        $this->assertNotNull($matrix, 'Section 2 of ' . self::IMPACT_MATRIX . ' is the impact matrix itself.');

        $absent = [];
        foreach (self::IMPACT_SURFACES as $surface) {
            if (!str_contains($matrix, $surface)) {
                $absent[] = $surface;
            }
        }

        $this->assertSame(
            [],
            $absent,
            'The requirement asks for the impact on the web, the customer app and the seller app. These columns are gone: '
            . implode(', ', $absent),
        );

        $rows = $this->tableRows($matrix);

        $this->assertGreaterThanOrEqual(
            10,
            count($rows),
            'The impact matrix prices ' . count($rows) . ' capabilities; it covered the GCC capability list.',
        );

        $thin = [];
        foreach ($rows as $row) {
            $priced = 0;
            foreach (array_slice($row, 1) as $cell) {
                if (mb_strlen(trim($cell)) > 20) {
                    $priced++;
                }
            }
            if ($priced < 4) {
                $thin[] = trim($row[0]) . ": only {$priced} surfaces priced";
            }
        }

        $this->assertSame([], $thin, "Capabilities with most of their surfaces unpriced:\n  " . implode("\n  ", $thin));
    }

    /**
     * The class a cell names: its first word, with any qualifier or sequel dropped. Report 04 writes three shapes besides the bare
     * class -- a parenthetical that NARROWS it (`Refactor (محدود)`, `Preserve (لا لمس)`, `New (PROPOSED)`), and a sequel that says what
     * comes AFTER it (`Preserve ثم Extend`, `Preserve ثم تجميد`: preserve now, extend or freeze later). Both leave the class the row is
     * in today as the first word, which is what a phase plan reads. `REUSE_CLASSIFICATION.md` maps the five onto the requirement's six.
     */
    private function classWord(string $cell): string
    {
        $cell = (string) preg_replace('/\s*\(.*$/u', '', $cell);

        return trim(explode(' ', trim($cell))[0]);
    }

    /** @return list<array{name: string, state: string, evidence: string}> the edges of section 5.2, header and rule rows dropped */
    private function edges(): array
    {
        $table = $this->reportSection(self::DEPENDENCY_MAP, '5.2');
        $this->assertNotNull($table, 'Section 5.2 of ' . self::DEPENDENCY_MAP . ' is the edge table.');

        $edges = [];
        foreach ($this->tableRows($table) as $row) {
            if (count($row) < 5) {
                continue;
            }
            $edges[] = ['name' => trim($row[0]), 'state' => trim($row[3]), 'evidence' => trim($row[4])];
        }

        return $edges;
    }



}
