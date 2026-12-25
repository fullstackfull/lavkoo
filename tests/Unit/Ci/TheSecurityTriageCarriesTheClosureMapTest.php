<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\ReadsTheP0ClosureMap;

/**
 * The public security triage carries the P0 closure map's verdict, id by id, and the two cannot drift apart.
 *
 * The triage lists 222 SEC ids and every one of its `status` cells reads `OPEN`, because that column is the state the restricted
 * annex's classification gave and this document closes nothing. The closure map, written two weeks later, reconstructed a state for
 * 27 of those ids from the Discovery-01 dossiers -- 23 explicit P0s and 4 conditional ones -- and for three weeks the two documents
 * sat side by side with nobody carrying one into the other. A reader of the triage alone saw 222 OPEN rows and could not tell that
 * seven of the P0s have a fix with a test behind it, or that 16 of them cannot be closed by anyone because the dossiers state no
 * fact for them.
 *
 * So the triage now has a column for the map's state, and this is what keeps the two honest:
 *
 *  - every id the map states is stated identically in the triage, byte for byte;
 *  - an id the map calls closed names the test that closed it, and that test is in the tree; an id nobody can recover says where it is
 *    cited and what holds that surface, and claims nothing;
 *  - every id the map does not cover reads the em dash, so a state cannot be invented for one of the other 195;
 *  - the map's own count table (its section 4) agrees with its own rows, which is where a stale summary would show;
 *  - and the triage's `status` column is still `OPEN` in all 222 rows, so carrying the map in did not quietly overwrite the
 *    annex-derived status with a verdict that was reconstructed rather than read.
 *
 * The last of those is the point of having two columns at all. The map says in its own words that no row of it should be treated as
 * the annex's wording; a document that replaced `status` with the reconstruction would lose exactly the distinction the map asks a
 * reader to keep.
 */
class TheSecurityTriageCarriesTheClosureMapTest extends TestCase
{
    use ReadsTheP0ClosureMap;

    private const TRIAGE = 'docs/gcc/audits/2026-11-12-1240-discovery-02-followup/01-security-triage-public.md';

    private const MAP = self::CLOSURE_MAP;

    /** The tracker card whose M1-V1 criterion quotes the map's section-4 tally back to a reader who will not re-derive it. */
    private const TRACKER = 'docs/gcc/tracker/axis-m-security-tests-and-deployment.md';

    /** The four state words section 4 counts, in the spelling both documents use. */
    private const STATE_WORDS = ['CLOSED-WITH-TEST', 'CODE-WITHOUT-TEST', 'OPEN', 'NOT-RECOVERABLE'];

    /** The ids the map covers: 23 explicit P0 in its section 2 and 4 conditional in its section 3. */
    private const IDS_THE_MAP_COVERS = 27;

    /** Every SEC id of the triage, which is also what its section 2 states as the total. */
    private const IDS_IN_THE_TRIAGE = 222;

    /** What the triage writes for an id the map does not cover. An em dash, not a hyphen: the table is written in Arabic. */
    private const NOT_COVERED = '—';

    /**
     * The tally over all 27 ids the map covers, counted from its own table and last moved on 2026-12-24.
     *
     * Its section 4 counts the 23 explicit ids only; the other 4 are the conditional P0s, which it counts in a sentence beneath the
     * table. So the figures here are that table's plus two closed and two not recoverable: 9 + 2 and 14 + 2. No id is OPEN.
     * ::test_the_maps_own_count_table_agrees_with_its_own_rows checks section 4 against the rows separately, on the CLOSED ids, which
     * is the state a reader is most likely to be told about and least likely to re-derive.
     *
     * RE-AUDITED 2026-12-21 under the owner's delegation of 2026-12-20: CLOSED went 7 to 9 and OPEN 4 to 2, because two rows the map
     * called OPEN had been closed weeks earlier by work that named the SURFACE and not the id, so nothing carried the closure back here.
     * `SEC-E14-09` (the seller registration limiter) was closed by `bd49746b` on 2026-12-14, `SEC-E15-01` (the unregistered test route
     * file) by `61490dee` on 2026-12-09. That is the failure mode this guard cannot catch and a person has to: it compares two documents
     * with each other, not either of them with the tree. It happened a third time in the re-audit itself, and that one was found on
     * 2026-12-22: `SEC-E11-17` (the integration centre) was read against the audit log's rule set and called open, while PR 219 and PR 228
     * had closed it on `main`. CLOSED went 9 to 10 and OPEN 2 to 1. On 2026-12-24 the last one followed, the same way again: PR 249 had
     * closed the wallet half of `SEC-E20-04` a day earlier without naming the id, so CLOSED went 10 to 11 and nothing is OPEN.
     * {@see DeferredRiskRegisterIsReachableTest} is what holds `DEFERRED_RISKS.md` to this map.
     *
     * LATER ON 2026-11-25: `SEC-E16-01` went FIXED-TEST-NOT-YET-RUN to CLOSED-WITH-TEST, so CLOSED went 6 to 7 and the fifth state is
     * gone from both documents. The customer app's CI executed its guard on run 50182388820, job 154758401387, four cases named -- the
     * step was added for exactly this, because the whole-suite jobs report with `--reporter failures-only` and never name a passing
     * case, so a criterion that needs its cases named needs a step of its own.
     */
    private const STATES_OVER_THE_TWENTY_SEVEN = [
        'CLOSED-WITH-TEST' => 11,
        'NOT-RECOVERABLE' => 16,
    ];

    /** The app repositories a row may name a test of. Their tests are not in this tree, so the row has to say whose test it is. */
    private const APP_REPOSITORIES = ['lavkooapp', 'lavkooappseller'];

    private const NOT_RECOVERABLE = 'NOT-RECOVERABLE';

    /** The documents that quote the tally over the 27 to a reader who will not open the map: what the launch waits on, and why. */
    private const QUOTES_THE_TALLY = [
        'docs/gcc/DEFERRED_RISKS.md',
        'docs/gcc/EXECUTIVE_ASSESSMENT.md',
        'docs/gcc/GO_NO_GO_TODAY.md',
    ];

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * The 4 conditional P0 ids, which live in the map's section 3 and are counted in a SENTENCE beneath section 4's table rather
     * than in it.
     *
     * Named here rather than parsed because the distinction is the triage's, not the map's layout: these are the ids the triage
     * files as "P0 مشروط" -- P0 only once a stated condition holds -- and the map inherits that grouping.
     *
     * @var list<string>
     */
    private const CONDITIONAL_IDS = ['SEC-E11-17', 'SEC-E15-01', 'SEC-E18-03', 'SEC-E22-05'];

    /**
     * The states of the 23 EXPLICIT P0 ids alone: what section 4's table is a count of.
     *
     * This separation was not needed until 2026-12-21, and its absence was a latent defect rather than a choice: the case below
     * compared section 4's table against EVERY row of the map, which agreed only while no conditional id was closed. The moment
     * SEC-E15-01 (conditional) went to CLOSED-WITH-TEST, the rows held 9 and the table correctly held 8, and the case failed on a
     * document that was right. A guard that goes red when the thing it guards becomes correct is worse than no guard.
     *
     * @return array<string, string>
     */
    private function theMapsExplicitStates(): array
    {
        return array_diff_key($this->closureMapStates(), array_flip(self::CONDITIONAL_IDS));
    }

    public function test_the_map_still_covers_the_ids_this_file_was_written_against(): void
    {
        $this->assertCount(
            self::IDS_THE_MAP_COVERS,
            $this->closureMapStates(),
            'the closure map covers a different number of ids than when this guard was written. If ids were added to it, carry them '
            . 'into the triage and raise IDS_THE_MAP_COVERS; if they were removed, say in the map why.',
        );
    }

    public function test_every_id_the_map_states_is_stated_identically_in_the_triage(): void
    {
        $theMap = $this->closureMapStates();
        $disagreements = [];

        foreach ($this->securityIdRowsOf(file: self::TRIAGE) as $cells) {
            [$id, $carried] = [$cells[0], (string) end($cells)];
            if (isset($theMap[$id]) && $theMap[$id] !== $carried) {
                $disagreements[] = "{$id}: the map says {$theMap[$id]}, the triage carries {$carried}";
            }
        }

        $this->assertSame(
            [],
            $disagreements,
            'the triage and the closure map disagree about a P0 id. One of them moved without the other, and a security register '
            . 'that contradicts itself is worse than one that is only out of date: ' . implode('; ', $disagreements),
        );
    }

    /**
     * The mapping is from an id to THE THING that closed it, so the state word alone is not the mapping. The row is read whole and not by
     * the position of its cells, because the text of a cell may hold a bar.
     */
    public function test_every_closed_id_names_the_test_that_closed_it_and_the_test_is_there(): void
    {
        $rows = array_filter(
            $this->securityIdRowsOf(file: self::MAP),
            static fn (array $cells): bool => end($cells) === self::CLOSED_WITH_TEST,
        );
        $this->assertNotSame([], $rows, 'the map closes no id, so this case reads nothing');

        foreach ($rows as $cells) {
            $this->assertNamesTestsThatAreThere(id: $cells[0], text: implode(' | ', $cells));
        }
    }

    /**
     * An id whose subject nobody can recover still has a place where the dossier cites it. The map gives the surface and the tests that
     * hold it today, says that the id itself is unknown, and claims no closure.
     */
    public function test_every_id_nobody_can_recover_has_its_surface_and_what_holds_it_and_claims_no_closure(): void
    {
        $unknown = array_keys(array_filter(
            $this->closureMapStates(),
            static fn (string $state): bool => $state === self::NOT_RECOVERABLE,
        ));
        preg_match_all('/^- \*\*(SEC-E\d+-\d+)\*\* \((E\d+:\d+)\): (.+)$/m', $this->contentsOfTheMap(), $entries, PREG_SET_ORDER);

        $this->assertSame($unknown, array_column($entries, 1), 'each id nobody can recover has one entry in section 8, and no other id has');

        foreach ($entries as [, $id, , $says]) {
            $this->assertStringStartsWith('the id itself is unknown. Surface: ', $says, $id . ' has to say that nobody knows what it is');
            $this->assertDoesNotMatchRegularExpression('/\b(closed|fixed|resolved)\b/i', $says, $id . ' is unknown and claims a closure');
            $this->assertNamesTestsThatAreThere(id: $id, text: $says);
        }
    }

    public function test_the_triage_states_nothing_for_an_id_the_map_does_not_cover(): void
    {
        $theMap = $this->closureMapStates();
        $invented = [];

        foreach ($this->securityIdRowsOf(file: self::TRIAGE) as $cells) {
            [$id, $carried] = [$cells[0], (string) end($cells)];
            if (!isset($theMap[$id]) && $carried !== self::NOT_COVERED) {
                $invented[] = "{$id} => {$carried}";
            }
        }

        $this->assertSame(
            [],
            $invented,
            'these ids carry a closure state that no map row supports. The restricted annex does not exist in this repository, so a '
            . 'state for an id outside the map was reconstructed from nothing: ' . implode(', ', $invented),
        );
    }

    public function test_every_id_the_map_covers_is_actually_in_the_triage(): void
    {
        $inTheTriage = array_map(static fn (array $cells): string => $cells[0], $this->securityIdRowsOf(file: self::TRIAGE));

        $this->assertSame(
            [],
            array_values(array_diff(array_keys($this->closureMapStates()), $inTheTriage)),
            'the closure map states an id the triage does not list, so carrying the map in silently dropped it',
        );
    }

    public function test_the_triages_own_status_column_still_reads_open_in_every_row(): void
    {
        $rows = $this->securityIdRowsOf(file: self::TRIAGE);
        $notOpen = [];

        foreach ($rows as $cells) {
            if ($cells[5] !== 'OPEN') {
                $notOpen[] = $cells[0] . ' => ' . $cells[5];
            }
        }

        $this->assertCount(self::IDS_IN_THE_TRIAGE, $rows, 'the triage lists a different number of SEC ids than its own section 2 states');
        $this->assertSame(
            [],
            $notOpen,
            "the triage's own status column no longer reads OPEN. That column is the annex's classification, not the closure map's "
            . 'reconstruction, and the map says expressly that no row of it is the annex\'s wording. Closing a row here needs the '
            . 'owner\'s signature, which this repository cannot hold: ' . implode(', ', $notOpen),
        );
    }

    public function test_the_tally_over_the_ids_the_map_covers_is_the_one_measured(): void
    {
        $tally = array_count_values(array_values($this->closureMapStates()));
        ksort($tally);
        $expected = self::STATES_OVER_THE_TWENTY_SEVEN;
        ksort($expected);

        $this->assertSame(
            $expected,
            $tally,
            'the closure map now reports a different mix of states. That is allowed -- a P0 closing is the point -- but the figure '
            . 'in this constant, the docblocks that quote it and the paragraph above the triage table all have to move with it.',
        );
    }

    /**
     * The go/no-go answer said for weeks that nobody could tell which P0 ids were closed, while the map told it id by id. A document that
     * quotes the tally says it in the map's own words, "11 are CLOSED-WITH-TEST", so that it can be held to the map's rows here.
     */
    public function test_every_document_that_quotes_the_tally_quotes_the_maps_own(): void
    {
        foreach (self::QUOTES_THE_TALLY as $document) {
            $text = (string) file_get_contents($this->repositoryRoot() . '/' . $document);

            foreach (array_count_values($this->closureMapStates()) as $state => $count) {
                preg_match_all('/\b(\d+)\s+(?:is|are)\s+' . preg_quote($state, '/') . '\b/', $text, $quoted);

                $this->assertSame(
                    [(string) $count],
                    $quoted[1],
                    $document . ' has to say once, in the map\'s words, that ' . $count . ' of the ids it covers are ' . $state,
                );
            }
        }
    }

    public function test_the_maps_own_count_table_agrees_with_its_own_rows(): void
    {
        $map = (string) file_get_contents($this->repositoryRoot() . '/' . self::MAP);
        $closedByItsRows = array_keys(array_filter(
            $this->theMapsExplicitStates(),
            static fn (string $state): bool => $state === 'CLOSED-WITH-TEST',
        ));
        sort($closedByItsRows);

        $this->assertMatchesRegularExpression(
            '/^\| CLOSED-WITH-TEST \| \*\*' . count($closedByItsRows) . '\*\* \| (.*) \|$/m',
            $map,
            'the closure map\'s count table states a different number of CLOSED-WITH-TEST ids than its own rows hold',
        );

        preg_match('/^\| CLOSED-WITH-TEST \| \*\*\d+\*\* \| (.*) \|$/m', $map, $cell);
        $closedByItsSummary = array_map('trim', explode(',', (string) ($cell[1] ?? '')));
        sort($closedByItsSummary);

        $this->assertSame(
            $closedByItsRows,
            $closedByItsSummary,
            'the closure map\'s count table names different CLOSED-WITH-TEST ids than its own rows do, so one of the two is stale',
        );
    }

    /**
     * The tracker's M1-V1 criterion quotes section 4's tally, and for a day it quoted a stale one.
     *
     * `SEC-E16-01` was fixed with its guard unrun, so the criterion invented a fifth state for it -- "6 CLOSED-WITH-TEST, 0
     * CODE-WITHOUT-TEST, 2 OPEN, 1 fixed this session with its guard not yet executed by CI, and 14 NOT-RECOVERABLE" -- and when the
     * guard ran, the map's own table moved to 7 and the criterion did not. Both cases above read the map against itself and the
     * triage; neither reads the sentence a session is most likely to believe, which is the one in the tracker.
     */
    public function test_the_trackers_statement_of_the_map_is_the_maps_own_count_table(): void
    {
        $line = $this->withoutWhatItUsedToSay($this->theTrackerLineThatQuotesTheMap());
        $counts = $this->theMapsExplicitCounts();

        foreach (self::STATE_WORDS as $state) {
            preg_match_all('/(\d+)\s+' . preg_quote($state, '/') . '(?![A-Z-])/', $line, $quoted);

            foreach ($quoted[1] as $figure) {
                $this->assertSame(
                    $counts[$state],
                    (int) $figure,
                    'the tracker criterion says ' . $figure . ' ' . $state . ' and section 4 of ' . self::MAP . ' says '
                    . $counts[$state] . '. One of the two is stale, and the tracker is the one a session reads first.',
                );
            }
        }
    }

    /** Section 4's table is the figure; its own prose beneath the table said "the 6 closed" for a day after the table said 7. */
    public function test_the_maps_prose_does_not_contradict_its_own_count_table(): void
    {
        $map = (string) file_get_contents($this->repositoryRoot() . '/' . self::MAP);
        $closed = $this->theMapsExplicitCounts()['CLOSED-WITH-TEST'];

        preg_match_all('/the (\d+) closed/', $map, $prose);

        $this->assertNotSame([], $prose[1], 'the map no longer says "the N closed" anywhere, so this case reads nothing');

        foreach ($prose[1] as $figure) {
            $this->assertSame(
                $closed,
                (int) $figure,
                'the map\'s prose says "the ' . $figure . ' closed" where its own count table says ' . $closed,
            );
        }
    }

    /**
     * A correction records the figure it replaced, and that record is not a claim.
     *
     * This guard went red the moment the criterion was corrected, on the "6 CLOSED-WITH-TEST" inside `used to read "..."` -- the
     * sentence saying what the stale line said. Rewriting that would make the correction claim the opposite of what it corrected,
     * which is the same trap `build_criterion_reference_register.php` carries a `DRIFT_IS_QUOTED` pattern for: a document that quotes
     * a stale figure as the example of staleness must be read past, not read as stating it.
     */
    private function withoutWhatItUsedToSay(string $line): string
    {
        return (string) preg_replace('/used to read "[^"]*"/', 'used to read a figure this guard does not read', $line);
    }

    /** @return array<string, int> section 4's table: state => the count it states, over the 23 explicit P0 ids */
    private function theMapsExplicitCounts(): array
    {
        $map = (string) file_get_contents($this->repositoryRoot() . '/' . self::MAP);
        $counts = [];

        foreach (self::STATE_WORDS as $state) {
            $found = preg_match('/^\| ' . preg_quote($state, '/') . ' \| \*\*(\d+)\*\* \|/m', $map, $cell) === 1;

            $this->assertTrue($found, self::MAP . ' section 4 no longer states a count for ' . $state);

            $counts[$state] = (int) $cell[1];
        }

        $this->assertSame(
            23,
            array_sum($counts),
            'section 4 of ' . self::MAP . ' says it counts the 23 explicit P0 ids and its four figures do not add up to 23',
        );

        return $counts;
    }

    /** Every test a text about an id names is in this tree, or is said to be an app repository's; and it names at least one. */
    private function assertNamesTestsThatAreThere(string $id, string $text): void
    {
        preg_match_all('/\b[A-Z]\w+Test\b/', $text, $classes);
        preg_match_all('#\btest/\w+_test\.dart\b#', $text, $ofAnApp);

        $this->assertNotSame([], [...$classes[0], ...$ofAnApp[0]], $id . ' names no test, so the map does not say what holds it');
        $this->assertSame(
            [],
            array_values(array_diff($classes[0], $this->testClassesOfTheTree())),
            $id . ' names a test that is not in the tree',
        );

        if ($ofAnApp[0] !== []) {
            $this->assertMatchesRegularExpression(
                '/`(?:' . implode('|', self::APP_REPOSITORIES) . ')`/',
                $text,
                $id . ' names a test of an app and not the repository it is in',
            );
        }
    }

    /** @return list<string> the name of every test class under tests/ */
    private function testClassesOfTheTree(): array
    {
        static $classes = null;

        return $classes ??= array_map(
            static fn (SplFileInfo $file): string => $file->getBasename('.php'),
            array_values(array_filter(
                iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->repositoryRoot() . '/tests')), false),
                static fn (SplFileInfo $file): bool => str_ends_with($file->getFilename(), 'Test.php'),
            )),
        );
    }

    private function contentsOfTheMap(): string
    {
        return (string) file_get_contents($this->repositoryRoot() . '/' . self::MAP);
    }

    /** The one criterion line of the tracker that cites the closure map by path, which is where its tally is quoted. */
    private function theTrackerLineThatQuotesTheMap(): string
    {
        $lines = array_filter(
            explode("\n", (string) file_get_contents($this->repositoryRoot() . '/' . self::TRACKER)),
            static fn (string $line): bool => str_contains($line, '2026-11-25-p0-security-id-closure-map.md')
                && str_starts_with(ltrim($line), '- ['),
        );

        $this->assertCount(
            1,
            $lines,
            'the tracker no longer holds exactly one criterion line citing ' . self::MAP . ', so this guard reads the wrong line',
        );

        return (string) reset($lines);
    }
}
