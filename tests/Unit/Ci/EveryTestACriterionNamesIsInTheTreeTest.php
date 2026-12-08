<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;
use SplFileInfo;

/**
 * A test class named on an acceptance criterion is a file a reader can open, or it is listed here with its reason (M3-13).
 *
 * `docs/gcc/tools/check_citations.php` followed 11,719 citations and reported **0 unresolved**, and that number is true of what it
 * follows: a citation to it is `<repo>:<path>:<line>`. A criterion that names its evidence as a CLASS -- "ATopUpCreditsWhatWasPaidTest
 * (10 tests / 19 assertions)" -- carries no path, so the checker counted no citation and found no fault. The trackers' most common form
 * of evidence was therefore the one form nothing checked, and a reader who went looking for a named class that is not in the tree spent
 * the search to find that out. That happened: `AMarketAccountCarriesItsOwnCompanyTest` was cited by `axis-e`:26 and by
 * `OPEN-FINANCIAL-DECISIONS.md`, and the nine cases it describes are in `tests/Feature/Wallet/MarketAccountCompanyTest.php` under another
 * name entirely.
 *
 * Measured when this guard was written, over the 1,769 criteria of the thirteen axis files: **five** names, of which **three were wrong**
 * -- the one above, "the three AiHelpersStaffAccessTest classes" (`axis-m`:202, three real classes with longer names), and
 * "CustomerPasswordResetApiTest and WebTest" (`axis-a`:507, where `WebTest` is the tail of `CustomerPasswordResetWebTest`). Three in
 * 1,769 is a small rate and a bad failure: each of the three sat on a `[MET]` row, so a criterion was marked proved by a file nobody
 * could open, which is exactly the claim this programme's evidence rules exist to make impossible.
 *
 * ## The rule, and why it is drawn this narrowly
 *
 * Only ACCEPTANCE CRITERION LINES are read -- the `- [MET]`, `- [CODED]` and `- [MISSING]` rows. A card's `(7) Tests` section and its
 * `(10) Next coding task` name tests too, and there the name of a test that does not exist is the point: `(10)` proposes work. Across the
 * same thirteen files 82 names resolve to nothing, and 77 of those are proposals in prose that are doing their job. Firing on them would
 * bury the three faults in eighty non-faults, which is the fastest way to teach a reader to ignore a guard.
 *
 * A name is also allowed to be absent when the criterion's own sentence says it is absent. Two do, and both are listed in
 * {@see NAMED_BUT_NOT_IN_THE_TREE} with the words that say so, because a list with a reason beside each entry is a thing a reviewer can
 * check, and a regular expression hunting for "was not written" in prose is not.
 *
 * ## What it does NOT check
 *
 * That the named test proves the criterion -- a person reads that, as the sibling guard
 * {@see ACardNeverSaysItHasNoTestWhileItsCriteriaCiteOneTest} also states of itself. And nothing about the two Flutter repositories: a
 * Dart test is `release_version_test.dart`, which this pattern cannot match and a backend CI job could not open, so Flutter evidence is
 * neither checked nor condemned here.
 */
class EveryTestACriterionNamesIsInTheTreeTest extends TestCase
{
    private const TRACKER = 'docs/gcc/tracker';

    /**
     * Names a criterion uses while saying, in its own sentence, that the test is not in the tree. The reason is the card's own words.
     *
     * Add an entry only after reading the line: a name belongs here when the criterion names a test it does NOT claim to have, and
     * belongs in the tree when the criterion cites it as evidence. An entry whose name has since been written as a file is reported by
     * {@see test_the_list_holds_no_name_that_is_now_in_the_tree}, so the list cannot quietly outlive its reason.
     */
    private const NAMED_BUT_NOT_IN_THE_TREE = [
        'PosOrderIdConcurrencyTest' => 'axis-d:308 names it as the card\'s own next task -- "what is still not proved, and is this card\'s next task, is the two-process PosOrderIdConcurrencyTest" -- and not as evidence for the mark.',
        'SettlementInStorefrontTest' => 'axis-a:301 says in so many words that it was never needed: "the test\'s own docblock names this as the case neither set could test alone, so no SettlementInStorefrontTest was needed or written".',
    ];

    public function test_every_test_class_a_criterion_names_is_a_file_in_this_tree(): void
    {
        $faults = [];
        foreach ($this->trackerFiles() as $file) {
            foreach ($this->unresolvedIn((string) file_get_contents($file), basename($file)) as $fault) {
                $faults[] = $fault;
            }
        }

        $this->assertSame(
            [],
            $faults,
            "These acceptance criteria name a test class that is no file under tests/. Correct the name to the file that holds the cases,\n"
            . "or, if the criterion means to name a test it does not have, add it to NAMED_BUT_NOT_IN_THE_TREE with the words that say so:\n  "
            . implode("\n  ", $faults),
        );
    }

    /** A guard over a file format is worth what it still reads: a tracker whose criteria stopped being found would pass for ever. */
    public function test_the_criteria_are_really_being_read(): void
    {
        $criteria = 0;
        $naming = 0;
        foreach ($this->trackerFiles() as $file) {
            foreach ($this->criterionLinesOf((string) file_get_contents($file)) as $line) {
                $criteria++;
                $naming += $this->namesIn($line['text']) === [] ? 0 : 1;
            }
        }

        $this->assertGreaterThan(1_500, $criteria, 'far fewer criteria were read than the 1,769 of 2026-12-08: the criterion row has probably changed shape');
        $this->assertGreaterThan(500, $naming, 'criteria are being found but no test name is being read out of any of them');
    }

    /** Every exception is a statement about today's tree, so one that has come true must be deleted rather than left standing. */
    public function test_the_list_holds_no_name_that_is_now_in_the_tree(): void
    {
        $written = array_values(array_filter(
            array_keys(self::NAMED_BUT_NOT_IN_THE_TREE),
            fn (string $name): bool => isset($this->testFiles()[$name]),
        ));

        $this->assertSame([], $written, 'these names are listed as not being in the tree and now are, so the list is out of date: ' . implode(', ', $written));
    }

    public function test_the_scan_fires_on_the_shape_it_describes_and_on_no_other(): void
    {
        $this->assertCount(
            1,
            $this->unresolvedIn('  - [MET] Something proved (NoSuchTestExistsAnywhereTest, 4 tests)', 'axis-planted.md'),
            'a criterion naming a class that is in no file is not reported, which is the whole of this guard',
        );

        // All three marks, because a criterion that is not yet proved cites tests too and an unopenable name misleads a reader of it
        // just as much. Narrowing the scan to `[MET]` passes every other case here, so without these two the claim in the name of this
        // method -- every criterion -- would be unproven.
        $this->assertCount(
            1,
            $this->unresolvedIn('  - [CODED] Something built (NoSuchTestExistsAnywhereTest drives it)', 'axis-planted.md'),
            'a CODED criterion is not read, so the scan is narrower than this guard says it is',
        );
        $this->assertCount(
            1,
            $this->unresolvedIn('  - [MISSING] Something not built (NoSuchTestExistsAnywhereTest pins the gap)', 'axis-planted.md'),
            'a MISSING criterion is not read, so the scan is narrower than this guard says it is',
        );

        $this->assertSame(
            [],
            $this->unresolvedIn('  - [MET] Something proved (' . self::class . ' proves it)', 'axis-planted.md'),
            'a criterion naming a class that IS a file is reported',
        );
        $this->assertSame(
            [],
            $this->unresolvedIn('  - [MET] Something proved (PosOrderIdConcurrencyTest is the next task)', 'axis-planted.md'),
            'a name the list excuses is reported',
        );
        $this->assertSame(
            [],
            $this->unresolvedIn('- **(10) Next coding task.** Write NoSuchTestExistsAnywhereTest', 'axis-planted.md'),
            'a proposal outside an acceptance criterion is reported, and proposing a test that does not exist is what section (10) is for',
        );
        $this->assertSame(
            [],
            $this->unresolvedIn('  - `none` No test: nothing is built (NoSuchTestExistsAnywhereTest would cover it)', 'axis-planted.md'),
            'a name in a (7) Tests row is reported',
        );
        $this->assertSame(
            [],
            $this->unresolvedIn('  - [MET] Proved on the app (release_version_test.dart of the customer app)', 'axis-planted.md'),
            'a Dart test is reported, and a backend job could not open one to check it',
        );
    }

    /** @return list<string> one entry per unresolved name, as `file:line  NAME` */
    private function unresolvedIn(string $text, string $file): array
    {
        $faults = [];
        foreach ($this->criterionLinesOf($text) as $line) {
            foreach ($this->namesIn($line['text']) as $name) {
                if (isset($this->testFiles()[$name]) || isset(self::NAMED_BUT_NOT_IN_THE_TREE[$name])) {
                    continue;
                }

                $faults[] = $file . ':' . $line['number'] . '  ' . $name;
            }
        }

        return $faults;
    }

    /** @return list<array{number: int, text: string}> */
    private function criterionLinesOf(string $text): array
    {
        $lines = [];
        foreach (explode("\n", $text) as $index => $line) {
            if (preg_match('/^\s+- \[(?:MET|CODED|MISSING)\]/', $line) === 1) {
                $lines[] = ['number' => $index + 1, 'text' => $line];
            }
        }

        return $lines;
    }

    /** @return list<string> the distinct PHP test class names one line names */
    private function namesIn(string $line): array
    {
        preg_match_all('/\b([A-Z][A-Za-z0-9]*Test)\b/', $line, $names);

        return array_values(array_unique($names[1]));
    }

    /**
     * Every PHP test of this repository, by class name.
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
        /** @var iterable<SplFileInfo> $iterator */
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root() . '/tests', FilesystemIterator::SKIP_DOTS));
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
