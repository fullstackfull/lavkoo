<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\WalksTheDocsHub;

/**
 * The two documents every session is told to open first describe the project as it IS (M3-01, axis-m:23).
 *
 * `CLAUDE.md` in all three repositories names a mandatory reading order, and `docs/gcc/README.md` and `docs/gcc/STATUS.md` are the first
 * two entries of it. On 2026-12-08 both were materially false, and in the direction nobody checks for -- they claimed LESS than the truth.
 * The hub's status line said "nothing is merged, deployed or verified in production" when rounds 14 to 18 had been merged into `main` two
 * days earlier; STATUS.md's own section headed "What is true today" said `main` is `c5c04b7b` and "has none of the GCC work", and its
 * opening sent the next reader to look for 134 draft pull requests, of which one exists. A reader who believes either one re-lands work
 * that is already on `main`, which is the one failure this programme's owner has named as unacceptable.
 *
 * So the section is checked rather than remembered. Five properties:
 *
 *   - the figures in "What is true today" are the ones `count.php` prints NOW -- the same mechanism, and the same one-command fix, as
 *     {@see ExecutiveAssessmentIsCurrentTest}. A criterion that moves in any axis file makes this section red until it is updated;
 *   - both documents name the newest round `EXECUTION_STATE.md` records. Round 20 will make them red the moment its first pass is
 *     written down, which is the earliest moment anybody could update them honestly;
 *   - neither says nothing is merged. That sentence was true until 2026-12-06 and can never be true again: a merge is not undone by a
 *     later state, so this is a flat refusal rather than a comparison. The dated history below the section keeps saying it, because
 *     there it is a reading taken on a date and is marked as one;
 *   - a count of open pull requests does not live in prose. It lives in the measurement of 2026-12-04, which exists because the count in
 *     this document went stale by 133;
 *   - the history is still there. Bringing the section up to date must not delete what it replaced: the 2026-11-18 reading (`c5c04b7b`
 *     and all) and the 2026-11-12 planning text both have to remain, marked superseded.
 *   - and the head those two documents name is the head the record DECLARES `main` to be. This is the property the five above could not
 *     see: a merge moves no figure, no round and no refusal, so on 2026-12-14 both documents still named `93551da3` while `main` had
 *     been `47b612a9` since the day before, and every check here was green. `EXECUTION_STATE.md` now carries one declared line, "`main`
 *     of record: `<head>`", which the record's own round prose must also name, so a head cannot be declared that nothing describes.
 *     The two first-read documents are read against it, and `COLLABORATION.md` and `DECISIONS.md` are read for a present-tense claim
 *     that disagrees with it. No network and no `git`: three documents agreeing is the whole check, with the record as the one that
 *     speaks. A shallow CI checkout therefore reads it exactly as a session does.
 *
 *   - and STATUS.md's OPENING names that round too, not only the section. The six properties above read the section headed "What is
 *     true today" and the hub's opening, so STATUS.md's own first paragraph was read by nothing: on 2026-12-14 it still said "Rounds 14
 *     to 18 are merged into `main` and round 19 is open" -- five rounds and six days stale -- while the section three lines below it
 *     correctly said seven rounds and `1a47e320`. The first thing a reader sees was the last thing checked, which is the same failure
 *     as the one this guard was written for, one paragraph higher up the page.
 *
 * Teeth, each confirmed red before this was committed: one figure changed by one; "Round 19" struck from the hub's opening; "nothing is
 * merged" put back into the status line; the retitled history section deleted; a count of draft pull requests written into the section.
 * For the head, four more: the declared line moved back to `93551da3`; the hub's opening left naming the head before it; the declared
 * line deleted; and `COLLABORATION.md` given a sentence saying `main` is some other commit.
 *
 * What this does NOT check: whether a sentence of the section is true. It checks that the figures come from the counter, that the round
 * is the current one, and that the two refusals are still written. A document cannot be made honest by a test; it can be stopped from
 * going quietly stale.
 */
class TheHubAndStatusDescribeTodayTest extends TestCase
{
    /** The hub is `WalksTheDocsHub::HUB`, which is the same README.md a reader starts at. */
    private const STATUS = 'STATUS.md';

    private const RECORD = 'EXECUTION_STATE.md';

    private const COUNTER = 'audits/2026-11-24-post-merge-assessment/count.php';

    private const TODAY = '## What is true today';

    /** The measurement a count of pull requests belongs in, rather than in either document's prose. */
    private const LANDSCAPE = 'audits/2026-12-04-pull-request-landscape/README.md';

    /** The one line of the record that says which commit `main` IS. Everything else in this programme reads `main`'s head from here. */
    private const DECLARED_HEAD = '/^\*\*`main` of record: `([0-9a-f]{7,40})`\*\*/m';

    /** A claim, in the present tense, about which commit `main` is. A dated past-tense reading is a record and is left alone. */
    private const A_CLAIM_ABOUT_MAIN = '/`main`\s*(?:is now|is|moved to|stands at|@)\s*\**`([0-9a-f]{7,40})`/i';

    /** The other canonical documents a session is told to read, which may not contradict the declared head either. */
    private const ALSO_CANONICAL = ['COLLABORATION.md', 'DECISIONS.md'];

    use WalksTheDocsHub;

    public function test_exactly_one_section_speaks_for_today(): void
    {
        $this->assertSame(
            1,
            preg_match_all('/^' . preg_quote(self::TODAY, '/') . '/m', $this->contentsOf(document: self::STATUS)),
            'STATUS.md must carry exactly one "' . self::TODAY . '" section: two of them is a reader choosing which one to believe',
        );
    }

    public function test_the_figures_it_states_are_the_counters_own(): void
    {
        $counted = $this->counted();
        $section = $this->todaySection();

        $this->assertSame(
            $counted['criteria'],
            $counted['met'] + $counted['coded'] + $counted['missing'],
            'the three states no longer sum to the criteria, so one of them is misread',
        );

        foreach (['requirements', 'criteria', 'met', 'coded', 'missing'] as $figure) {
            $this->assertStringContainsString(
                number_format($counted[$figure]),
                $section,
                "\"What is true today\" does not carry the {$figure} figure " . number_format($counted[$figure]) . ' the counter prints '
                . 'now. THIS IS THE GUARD DOING ITS JOB: a criterion moved, so the section is out of date. Read '
                . '`php docs/gcc/tools/refresh_executive_assessment.php` for the new figures and write them here. Do not relax this test.',
            );
        }

        foreach ([$counted['met'], $counted['met'] + $counted['coded']] as $share) {
            $this->assertStringContainsString(
                number_format($share) . ' of ' . number_format($counted['criteria']),
                $section,
                'the section must state what is proven and what is in code as shares of the criteria, not as bare counts',
            );
        }

        $this->assertStringContainsString(
            'count.php',
            $section,
            'the section must name the script its figures come from, or the next reader has no way to check one',
        );
        $this->assertFileExists(
            $this->repositoryRoot() . '/' . self::DOCS . '/' . self::COUNTER,
            'the counter every figure of this programme comes from has moved',
        );
    }

    public function test_both_documents_name_the_newest_round_the_record_carries(): void
    {
        $round = $this->newestRound();

        foreach ([self::STATUS => $this->todaySection(), self::HUB => $this->hubOpening()] as $document => $text) {
            $this->assertMatchesRegularExpression(
                '/round\s+' . $round . '\b/i',
                $text,
                "{$document} does not mention round {$round}, which is the newest round " . self::RECORD . ' records. THIS IS THE GUARD '
                . 'DOING ITS JOB: a round was written down and the two documents a session opens first still describe the one before it.',
            );
        }
    }

    public function test_the_status_opening_names_the_newest_round_as_well_as_the_section(): void
    {
        $round = $this->newestRound();

        $this->assertMatchesRegularExpression(
            '/round\s+' . $round . '\b/i',
            $this->statusOpening(),
            'STATUS.md\'s opening -- everything above "' . self::TODAY . '", which is the first thing a reader sees -- does not mention '
            . "round {$round}. THIS IS THE GUARD DOING ITS JOB: on 2026-12-14 that opening still read \"Rounds 14 to 18 are merged into "
            . '`main` and round 19 is open" while five rounds had merged and the section below was correct, because this guard read the '
            . 'section and the hub and not this line. Bring the opening up to date in the same pass that writes the round down.',
        );
    }

    public function test_neither_says_nothing_is_merged(): void
    {
        foreach ([self::STATUS => $this->todaySection(), self::HUB => $this->hubOpening()] as $document => $text) {
            $this->assertDoesNotMatchRegularExpression(
                '/nothing\s+(?:is|has been|was)\s+merged/i',
                $text,
                "{$document} still says nothing is merged. Rounds 14 to 18 are on `main`; that sentence was a true reading until "
                . '2026-12-06 and cannot become true again. Say what is NOT done instead -- nothing is deployed, G0 is open -- which is '
                . 'both true and the thing the owner needs to know.',
            );
        }
    }

    public function test_a_count_of_open_pull_requests_lives_in_the_measurement_and_not_in_prose(): void
    {
        foreach ([self::STATUS => $this->todaySection(), self::HUB => $this->hubOpening()] as $document => $text) {
            $this->assertDoesNotMatchRegularExpression(
                '/\d+\s+(?:draft|open)\s+pull\s+requests?/i',
                $text,
                "{$document} carries its own count of draft or open pull requests. That count is what went stale by 133: point at "
                . self::LANDSCAPE . ' instead, which is a read rather than a memory.',
            );
        }

        $this->assertStringContainsString(
            self::LANDSCAPE,
            $this->todaySection(),
            'the section must point at the pull-request measurement, or the count it refuses to carry is nowhere',
        );
        $this->assertFileExists($this->repositoryRoot() . '/' . self::DOCS . '/' . self::LANDSCAPE, 'the measurement it points at has moved');
    }

    public function test_it_says_what_is_not_done(): void
    {
        $section = $this->todaySection();

        foreach (['deployed', 'G0', '698aa1e'] as $refusal) {
            $this->assertStringContainsString(
                $refusal,
                $section,
                "a section that lists what is merged and not that nothing is deployed, that the gate is open, and which commit the pilot "
                . "server actually runs ({$refusal} is missing) reads as a clearance",
            );
        }
    }

    public function test_the_history_the_section_replaced_is_still_there(): void
    {
        $text = $this->contentsOf(document: self::STATUS);

        $this->assertStringContainsString(
            '## What was true up to 2026-11-20, kept as history',
            $text,
            'the 2026-11-18 to 2026-11-20 reading was retitled, not deleted; deleting it loses the only record of what was believed then',
        );
        $this->assertStringContainsString(
            'c5c04b7b',
            $text,
            'the head that reading named has gone from the file, so the correction cannot be followed',
        );
        $this->assertStringContainsString(
            'History: planning status of 2026-11-12 (superseded)',
            $text,
            'the discovery-stage planning text must stay as marked history',
        );
    }

    public function test_both_are_reached_by_following_links_from_the_hub(): void
    {
        $reached = $this->documentsReachableFromTheHub();

        $this->assertArrayHasKey(self::STATUS, $reached, 'nothing a reader opens leads to STATUS.md');
        $this->assertArrayHasKey(self::RECORD, $reached, 'nothing a reader opens leads to the file this programme is resumed from');
        $this->assertArrayNotHasKey('NO_DOCUMENT_LINKS_THIS.md', $reached, 'the walk reaches names that are in no link at all');
    }

    public function test_the_record_declares_exactly_one_current_main_head(): void
    {
        $record = $this->contentsOf(document: self::RECORD);

        $this->assertSame(
            1,
            preg_match_all(self::DECLARED_HEAD, $record, $matches),
            self::RECORD . ' must declare exactly one "`main` of record: `<head>`" line. It is the single place this programme says '
            . 'which commit `main` IS, and two of them is a reader choosing which one to believe.',
        );

        $head = $matches[1][0];

        $this->assertGreaterThanOrEqual(
            2,
            substr_count($record, $head),
            "the declared head `{$head}` appears nowhere else in " . self::RECORD . ', so no pass of this record describes the merge '
            . 'that put it on `main`. Declare a head in the same pass that records its merge, never on its own.',
        );
    }

    public function test_both_documents_name_the_main_head_the_record_declares(): void
    {
        $head = $this->declaredMainHead();

        foreach ([self::STATUS => $this->todaySection(), self::HUB => $this->hubOpening()] as $document => $text) {
            $this->assertStringContainsString(
                $head,
                $text,
                "{$document} does not name `{$head}`, the head " . self::RECORD . ' declares `main` to be. THIS IS THE GUARD DOING ITS '
                . 'JOB: a pull request merged, `main` moved, and the two documents a session opens first still describe the head before '
                . 'it. A merge moves no figure, no round and no refusal, which is why nothing else here can see one.',
            );
        }
    }

    public function test_no_canonical_document_names_a_different_main_head(): void
    {
        $head = $this->declaredMainHead();
        $documents = [self::STATUS => $this->todaySection(), self::HUB => $this->hubOpening()];

        foreach (self::ALSO_CANONICAL as $document) {
            $documents[$document] = $this->contentsOf(document: $document);
        }

        foreach ($documents as $document => $text) {
            preg_match_all(self::A_CLAIM_ABOUT_MAIN, $text, $claims);

            foreach ($claims[1] as $claim) {
                $claimed = strtolower($claim);

                $this->assertTrue(
                    str_starts_with($claimed, $head) || str_starts_with($head, $claimed),
                    "{$document} says `main` is `{$claimed}` while " . self::RECORD . " declares `{$head}`. One of the two is stale, and "
                    . 'a reader who believes the wrong one re-lands work that is already on `main`. A commit that WAS `main` on a date '
                    . 'belongs in a section that says so, not in a sentence written in the present tense.',
                );
            }
        }
    }

    /** What `count.php` prints for the whole tracker now. */
    private function counted(): array
    {
        $output = [];
        $status = 1;

        exec(
            escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($this->repositoryRoot() . '/' . self::DOCS . '/' . self::COUNTER) . ' 2>&1',
            $output,
            $status,
        );

        $this->assertSame(0, $status, "count.php did not run, so nothing here could be checked:\n" . implode("\n", $output));

        foreach ($output as $line) {
            if (preg_match('/^ALL\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s/', $line, $match) === 1) {
                return [
                    'requirements' => (int) $match[1],
                    'criteria' => (int) $match[2],
                    'met' => (int) $match[3],
                    'coded' => (int) $match[4],
                    'missing' => (int) $match[5],
                ];
            }
        }

        $this->fail("count.php no longer prints a total row:\n" . implode("\n", $output));
    }

    /** The commit `EXECUTION_STATE.md` declares `main` to be. */
    private function declaredMainHead(): string
    {
        $this->assertSame(
            1,
            preg_match(self::DECLARED_HEAD, $this->contentsOf(document: self::RECORD), $match),
            self::RECORD . ' carries no "`main` of record" line, so no document can be checked against it. Write one: it is how a merge '
            . 'reaches the two documents a session opens first.',
        );

        return $match[1];
    }

    /** The highest round number `EXECUTION_STATE.md` has a section for. */
    private function newestRound(): int
    {
        preg_match_all('/^## Round (\d+)/m', $this->contentsOf(document: self::RECORD), $matches);

        $this->assertNotEmpty($matches[1], self::RECORD . ' has no round sections at all, so no document can be checked against it');

        return max(array_map('intval', $matches[1]));
    }

    /** STATUS.md's opening: everything above the section that speaks for today, which is what a reader reads first. */
    private function statusOpening(): string
    {
        $text = $this->contentsOf(document: self::STATUS);
        $start = strpos($text, self::TODAY);

        $this->assertNotFalse($start, 'STATUS.md has no "' . self::TODAY . '" section');

        return substr($text, 0, $start);
    }

    /** "What is true today", up to the next section. */
    private function todaySection(): string
    {
        $text = $this->contentsOf(document: self::STATUS);
        $start = strpos($text, self::TODAY);

        $this->assertNotFalse($start, 'STATUS.md has no "' . self::TODAY . '" section');

        $next = strpos($text, "\n## ", $start + strlen(self::TODAY));

        return $next === false ? substr($text, $start) : substr($text, $start, $next - $start);
    }

    /** The hub's opening: everything a reader sees before its first section, which is where its status line lives. */
    private function hubOpening(): string
    {
        $text = $this->contentsOf(document: self::HUB);
        $next = strpos($text, "\n## ");

        return $next === false ? $text : substr($text, 0, $next);
    }
}
