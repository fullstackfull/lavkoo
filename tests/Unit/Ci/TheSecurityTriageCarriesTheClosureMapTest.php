<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The public security triage carries the P0 closure map's verdict, id by id, and the two cannot drift apart.
 *
 * The triage lists 222 SEC ids and every one of its `status` cells reads `OPEN`, because that column is the state the restricted
 * annex's classification gave and this document closes nothing. The closure map, written two weeks later, reconstructed a state for
 * 27 of those ids from the Discovery-01 dossiers -- 23 explicit P0s and 4 conditional ones -- and for three weeks the two documents
 * sat side by side with nobody carrying one into the other. A reader of the triage alone saw 222 OPEN rows and could not tell that
 * six of the P0s have a fix with a test behind it, or that 16 of them cannot be closed by anyone because the dossiers state no fact
 * for them.
 *
 * So the triage now has a column for the map's state, and this is what keeps the two honest:
 *
 *  - every id the map states is stated identically in the triage, byte for byte;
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
    private const TRIAGE = 'docs/gcc/audits/2026-11-12-1240-discovery-02-followup/01-security-triage-public.md';

    private const MAP = 'docs/gcc/audits/2026-11-25-p0-security-id-closure-map.md';

    /** The ids the map covers: 23 explicit P0 in its section 2 and 4 conditional in its section 3. */
    private const IDS_THE_MAP_COVERS = 27;

    /** Every SEC id of the triage, which is also what its section 2 states as the total. */
    private const IDS_IN_THE_TRIAGE = 222;

    /** What the triage writes for an id the map does not cover. An em dash, not a hyphen: the table is written in Arabic. */
    private const NOT_COVERED = '—';

    /**
     * The tally over all 27 ids the map covers, counted from its own table on 2026-12-17.
     *
     * Its section 4 counts the 23 explicit ids only; the other 4 are the conditional P0s, which it counts in a sentence beneath the
     * table. So CLOSED-WITH-TEST and NOT-RECOVERABLE agree between the two readings and OPEN does not: 2 explicit and 2 conditional.
     * ::test_the_maps_own_count_table_agrees_with_its_own_rows checks section 4 against the rows separately, on the CLOSED ids, which
     * is the state a reader is most likely to be told about and least likely to re-derive.
     *
     * LATER THE SAME DAY: `SEC-E16-01` went FIXED-TEST-NOT-YET-RUN to CLOSED-WITH-TEST, so CLOSED went 6 to 7 and the fifth state is
     * gone from both documents. The customer app's CI executed its guard on run 50182388820, job 154758401387, four cases named -- the
     * step was added for exactly this, because the whole-suite jobs report with `--reporter failures-only` and never name a passing
     * case, so a criterion that needs its cases named needs a step of its own.
     */
    private const STATES_OVER_THE_TWENTY_SEVEN = [
        'CLOSED-WITH-TEST' => 7,
        'NOT-RECOVERABLE' => 16,
        'OPEN' => 4,
    ];

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return list<list<string>> the cells of every row of every pipe table whose first cell is a SEC id */
    private function rowsOf(string $file): array
    {
        $rows = [];
        foreach (explode("\n", (string) file_get_contents($this->repositoryRoot() . '/' . $file)) as $line) {
            if (!str_starts_with($line, '| SEC-')) {
                continue;
            }
            $rows[] = array_map('trim', explode('|', trim(trim($line), '|')));
        }

        return $rows;
    }

    /** @return array<string, string> id => the state its row ends with */
    private function theMapsStates(): array
    {
        $states = [];
        foreach ($this->rowsOf(self::MAP) as $cells) {
            $states[$cells[0]] = (string) end($cells);
        }

        return $states;
    }

    public function test_the_map_still_covers_the_ids_this_file_was_written_against(): void
    {
        $this->assertCount(
            self::IDS_THE_MAP_COVERS,
            $this->theMapsStates(),
            'the closure map covers a different number of ids than when this guard was written. If ids were added to it, carry them '
            . 'into the triage and raise IDS_THE_MAP_COVERS; if they were removed, say in the map why.',
        );
    }

    public function test_every_id_the_map_states_is_stated_identically_in_the_triage(): void
    {
        $theMap = $this->theMapsStates();
        $disagreements = [];

        foreach ($this->rowsOf(self::TRIAGE) as $cells) {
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

    public function test_the_triage_states_nothing_for_an_id_the_map_does_not_cover(): void
    {
        $theMap = $this->theMapsStates();
        $invented = [];

        foreach ($this->rowsOf(self::TRIAGE) as $cells) {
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
        $inTheTriage = array_map(static fn (array $cells): string => $cells[0], $this->rowsOf(self::TRIAGE));

        $this->assertSame(
            [],
            array_values(array_diff(array_keys($this->theMapsStates()), $inTheTriage)),
            'the closure map states an id the triage does not list, so carrying the map in silently dropped it',
        );
    }

    public function test_the_triages_own_status_column_still_reads_open_in_every_row(): void
    {
        $rows = $this->rowsOf(self::TRIAGE);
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
        $tally = array_count_values(array_values($this->theMapsStates()));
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

    public function test_the_maps_own_count_table_agrees_with_its_own_rows(): void
    {
        $map = (string) file_get_contents($this->repositoryRoot() . '/' . self::MAP);
        $closedByItsRows = array_keys(array_filter(
            $this->theMapsStates(),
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
}
