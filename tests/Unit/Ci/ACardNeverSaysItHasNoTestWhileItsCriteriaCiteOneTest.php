<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * No tracker card says it has no test while every one of its own criteria cites a test that exists (M3-13).
 *
 * Each card carries the same fact twice. Section `(7) Tests` summarises what covers the card; section `(9) Acceptance criteria`
 * cites, criterion by criterion, the test that proved each one. Two records of one fact are two records that can disagree, and when this
 * guard was written **51 rows across 50 cards** disagreed: `(7)` read `none` while every criterion in `(9)` was `[MET]` and named a PHP test
 * sitting in this repository.
 *
 * They are not lies; they are the ORIGINAL READING, written during discovery when nothing was built, in the words of that moment -- "No
 * test: nothing is built", "No test of ThemePreviewToken, the preview payload or NoIndexThemePreview exists in any tree". The programme then
 * built all of it, recorded each criterion MET with its citation in `(9)`, and never went back to `(7)`. So a section that describes a tree
 * from three weeks ago reads, to anyone scanning the card, as the state of the tree today.
 *
 * The cost is measured, not supposed: one session's task spent a whole pass re-deriving nine such rows from scratch, because the fastest way
 * to tell a stale row from a precise one is to open the file it names and read it. That is the work this guard exists to stop repeating.
 *
 * ## The rule, and why it is drawn this narrowly
 *
 * A card is reported only when ALL THREE hold:
 *
 *   1. every criterion in `(9)` is `[MET]` -- so the card's own record says there is nothing left to prove;
 *   2. `(9)` cites at least one `*Test` that exists as a PHP file in THIS repository -- not a path, not a Dart test, something a reader here
 *      can open;
 *   3. a row in `(7)` still opens with `none`.
 *
 * Every weaker rule was rejected for a reason. Fire on a card with ANY met criterion and the guard would condemn rows that are doing their
 * job: a card of six criteria where five are proven and the sixth is not may say `none` about the sixth, and that is the most useful sentence
 * on the card. Fire without checking the test EXISTS and a renamed file would read as coverage. Fire on Flutter tests and the backend CI jobs
 * -- which have one repository -- would report cards whose evidence they cannot see, so the guard would be telling the truth in one job and
 * lying in another. Hence: all-MET, a PHP test, present here. What that leaves uncovered is stated rather than hidden -- a card with one open
 * criterion can still carry a stale `none`, and this guard will not find it.
 *
 * ## What it does NOT check
 *
 * Whether the cited test actually proves the criterion. No test can check that; a person reads it. This checks only that a card does not
 * contradict itself, which is the failure that wastes a reader's time whether or not the citations are good.
 *
 * ## The one shape the rule gets wrong, and what is done about it
 *
 * ROUND 20, 2026-12-14: the first card appeared whose criteria are ALL met and whose `none` row is still the truest line on it, because
 * the row is about something no criterion of the card covers. I1-09's five criteria are about push and e-mail; its `none` row is about
 * SMS and WhatsApp, which are in section `(5) What remains` and in no criterion at all. Deleting that row would hide a real gap, and
 * widening the rule to read what a row is ABOUT is a judgement no scan makes. So such a card is REGISTERED by name with its reason, and
 * the register is checked in both directions: an entry whose card the scan would no longer report fails, so it cannot rot into a
 * standing excuse. Reading I1-09 also found two clauses of the row that WERE stale -- a failed FCM send and the delivery log, both
 * driven by `NotificationAttemptsAreStoredAndRetriedTest` -- which were corrected in the same pass, so the register holds a row that
 * has been read rather than one that was merely excused.
 */
class ACardNeverSaysItHasNoTestWhileItsCriteriaCiteOneTest extends TestCase
{
    private const TRACKER = 'docs/gcc/tracker';

    /**
     * A card whose `none` row is about something none of its criteria covers, by file and card, with the reason.
     *
     * Keyed by the CARD and not by a line number, because a line moves whenever anything above it is edited and a register keyed on
     * one would excuse whatever took its place.
     *
     * @var array<string, string>
     */
    private const A_NONE_ROW_ABOUT_SOMETHING_NO_CRITERION_COVERS = [
        'axis-i-marketing-policies-and-operations.md:I1-09' => 'All five criteria are about PUSH and E-MAIL -- one referral '
            . 'notification, one abandoned-cart reminder, a replayed business event, what every attempt stores, and a failed send '
            . 'retried a capped number of times -- and every one of them is proven. The `none` row is about SMS and WhatsApp, which the card '
            . 'carries in section (5) as what remains and which no criterion of it mentions, so the row and the criteria are about '
            . 'different things and neither is stale.',
    ];

    public function test_no_card_claims_no_test_while_all_its_criteria_cite_tests_that_exist(): void
    {
        $contradictions = [];
        foreach ($this->trackerFiles() as $file) {
            foreach ($this->contradictionsIn((string) file_get_contents($file), basename($file)) as $contradiction) {
                $contradictions[] = $contradiction;
            }
        }

        $this->assertSame([], $contradictions, "These cards say they have no test while every criterion of theirs cites one that is in this tree:\n  " . implode("\n  ", $contradictions));
    }

    /** The guard reads real cards: a tracker that stopped being parsed would report nothing and pass for ever. */
    public function test_the_cards_are_really_being_read(): void
    {
        $cards = 0;
        $withCriteria = 0;
        foreach ($this->trackerFiles() as $file) {
            foreach ($this->cardsIn((string) file_get_contents($file)) as $card) {
                $cards++;
                $withCriteria += $this->criteriaMarksOf($card['body']) === [] ? 0 : 1;
            }
        }

        $this->assertGreaterThan(300, $cards, 'far fewer cards were read than the 359 of 2026-12-08: the card heading has probably changed shape');
        $this->assertGreaterThan(300, $withCriteria, 'cards are being found but their acceptance criteria are not');
    }

    public function test_every_registered_card_is_one_the_scan_would_otherwise_report(): void
    {
        $wouldReport = [];

        foreach ($this->trackerFiles() as $file) {
            $text = (string) file_get_contents($file);

            foreach ($this->cardsIn($text) as $card) {
                $marks = $this->criteriaMarksOf($card['body']);

                if ($marks === [] || array_filter($marks, static fn (string $mark): bool => $mark !== 'MET') !== []) {
                    continue;
                }

                if ($this->citedTestsThatExist($card['body']) === []
                    || $this->noneRowsOf($card['body'], $text, $card['offset']) === []) {
                    continue;
                }

                $wouldReport[] = basename($file) . ':' . $card['id'];
            }
        }

        foreach (self::A_NONE_ROW_ABOUT_SOMETHING_NO_CRITERION_COVERS as $card => $reason) {
            $this->assertContains(
                $card,
                $wouldReport,
                "{$card} is registered as a card whose `none` row is about something no criterion covers, and the scan would not "
                    . 'report it any more: the row or the criteria changed, so take the entry out rather than leave a standing excuse',
            );
            $this->assertGreaterThan(
                120,
                strlen($reason),
                "{$card} is registered without a reason long enough to be one; which of its criteria the row is NOT about has to be "
                    . 'written down, or the register is a way of silencing the guard',
            );
        }
    }

    /**
     * Each of the three conditions is necessary: planted cards prove the guard fires on the shape it describes and on no other.
     */
    public function test_the_scan_fires_on_the_shape_it_describes_and_on_no_other(): void
    {
        $met = '  - [MET] Something true (ACardNeverSaysItHasNoTestWhileItsCriteriaCiteOneTest proves it)';
        $open = '  - [CODED] Something not yet proven (no evidence)';
        $none = '  - `none` No test: nothing is built (-)';
        $cited = '  - `ci` Something covers it';

        $this->assertCount(1, $this->contradictionsIn($this->card($none, $met), 'axis-planted.md'), 'the shape this guard exists for is not reported');

        $this->assertSame([], $this->contradictionsIn($this->card($cited, $met), 'axis-planted.md'), 'a card with no `none` row is reported');
        $this->assertSame([], $this->contradictionsIn($this->card($none, $met . "\n" . $open), 'axis-planted.md'), 'a card with an open criterion is reported, and its `none` row may be the most useful line on it');
        $this->assertSame([], $this->contradictionsIn($this->card($none, '  - [MET] Something true (NoSuchTestExistsAnywhereTest)'), 'axis-planted.md'), 'a card citing a test that is not in this tree is reported');
        $this->assertSame([], $this->contradictionsIn($this->card($none, '  - [MET] Something true (release_version_test.dart of the customer app)'), 'axis-planted.md'), 'a card whose only citation is a Dart test is reported, which a one-repository CI job could not check');
        $this->assertSame([], $this->contradictionsIn($this->card($none, ''), 'axis-planted.md'), 'a card with no criteria at all is reported');
    }

    /** A card in the shape the trackers are written in, with the given `(7)` rows and `(9)` criteria. */
    private function card(string $testRows, string $criteria): string
    {
        return "#### Z-01. A planted card\n\n- **(7) Tests.**\n{$testRows}\n- **(8) Dependencies and blockers.** none\n- **(9) Acceptance criteria.**\n{$criteria}\n- **(10) Next coding task.** none\n";
    }

    /** @return list<string> one entry per contradicting `(7)` row, as `file:line  CARD  what it says` */
    private function contradictionsIn(string $text, string $file): array
    {
        $found = [];
        foreach ($this->cardsIn($text) as $card) {
            $marks = $this->criteriaMarksOf($card['body']);
            if ($marks === [] || array_filter($marks, static fn (string $mark): bool => $mark !== 'MET') !== []) {
                continue;
            }

            if ($this->citedTestsThatExist($card['body']) === []) {
                continue;
            }

            if (isset(self::A_NONE_ROW_ABOUT_SOMETHING_NO_CRITERION_COVERS[$file . ':' . $card['id']])) {
                continue;
            }

            foreach ($this->noneRowsOf($card['body'], $text, $card['offset']) as $line => $row) {
                $found[] = $file . ':' . $line . '  ' . $card['id'] . '  ' . mb_strimwidth($row, 0, 110, '...');
            }
        }

        return $found;
    }

    /** @return list<array{id: string, body: string, offset: int}> */
    private function cardsIn(string $text): array
    {
        preg_match_all('/^#### ([A-Z][\w\-.]*\d[\w\-.]*)\.\s/m', $text, $headings, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        $cards = [];
        foreach ($headings as $index => $heading) {
            $start = $heading[0][1];
            $end = $headings[$index + 1][0][1] ?? strlen($text);
            $cards[] = ['id' => $heading[1][0], 'body' => substr($text, $start, $end - $start), 'offset' => $start];
        }

        return $cards;
    }

    /** @return list<string> the mark of every acceptance criterion of a card, in order */
    private function criteriaMarksOf(string $card): array
    {
        $section = $this->sectionOf($card, '\(9\) Acceptance criteria', '^- \*\*\(10\)|^- \*\*Open owner|^- \*\*Verifier');
        preg_match_all('/^\s+- \[([A-Z][A-Z \/]*)\]/m', $section, $marks);

        return array_map('trim', $marks[1]);
    }

    /** @return list<string> the tests a card's criteria cite that are PHP files of this repository */
    private function citedTestsThatExist(string $card): array
    {
        $section = $this->sectionOf($card, '\(9\) Acceptance criteria', '^- \*\*\(10\)|^- \*\*Open owner|^- \*\*Verifier');
        preg_match_all('/\b([A-Z][A-Za-z0-9]*Test)\b/', $section, $names);

        return array_values(array_unique(array_filter($names[1], fn (string $name): bool => $this->testFiles()[$name] ?? false)));
    }

    /**
     * @return array<int, string> the `(7)` rows that open with `none`, by their line number in the whole file
     */
    private function noneRowsOf(string $card, string $text, int $offset): array
    {
        $section = $this->sectionOf($card, '\(7\) Tests', '^- \*\*\(8\)');
        if ($section === '') {
            return [];
        }

        $at = $offset + (int) strpos($card, $section);
        $rows = [];
        foreach (explode("\n", $section) as $index => $row) {
            if (preg_match('/^\s+- `none`/', $row) === 1) {
                $rows[substr_count(substr($text, 0, $at), "\n") + 1 + $index] = trim($row);
            }
        }

        return $rows;
    }

    private function sectionOf(string $card, string $opens, string $closes): string
    {
        return preg_match('/^- \*\*' . $opens . '\.\*\*(.*?)(?=' . $closes . '|\z)/ms', $card, $match) === 1 ? $match[1] : '';
    }

    /**
     * Every PHP test of this repository, by class name. Built once: the guard asks about a few hundred names.
     *
     * @return array<string, true>
     */
    private function testFiles(): array
    {
        static $files = null;
        if ($files !== null) {
            return $files;
        }

        $files = [];
        /** @var iterable<\SplFileInfo> $iterator */
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root() . '/tests', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $entry) {
            if ($entry->isFile() && str_ends_with($entry->getFilename(), 'Test.php')) {
                $files[substr($entry->getFilename(), 0, -4)] = true;
            }
        }

        return $files;
    }

    /** @return list<string> */
    private function trackerFiles(): array
    {
        $files = glob($this->root() . '/' . self::TRACKER . '/axis-*.md') ?: [];
        sort($files);

        return $files;
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
