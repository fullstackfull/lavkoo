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

    /**
     * Method names a criterion names while recording that they are NOT what the tree holds, each beside the name that is.
     *
     * The trackers correct themselves by dating a correction rather than by rewriting what they said, so a name that was once right stays
     * on the card with the real one next to it. Every entry below is of that shape, and the reason names where the real method is -- which
     * is the thing a reader of the card actually needs. An entry whose name has since been written is reported by
     * {@see test_the_method_list_holds_no_name_that_is_now_in_the_tree}.
     */
    private const METHODS_NAMED_BUT_NOT_IN_THE_TREE = [
        'test_config_route_and_controller_are_untouched_by_storefronts' => 'axis-a:189 keeps the name its citation used while naming the two methods of StorefrontListApiTest that carry the clause (::test_the_config_route_is_not_narrowed_by_a_storefront and ::test_endpoint_has_no_storefront_middleware_and_needs_no_auth); corrected 2026-12-08.',
        'test_a_capture_with_a_thirty_two_character_reference_is_excluded_though_the_order_column_now_holds_it' => 'axis-d:609 records this as the name the pin had while the exclusion existed; the method is now ::test_a_capture_with_a_thirty_two_character_reference_and_no_order_is_reported_now_that_the_column_holds_it, the constant having been raised to 100; corrected 2026-12-08.',
        'test_vendor_panel_delivery_currently_credits_the_referee_instead_of_the_referrer' => 'axis-e:372 names it and says in the same sentence that it "is now `..._credits_the_referrer_and_not_the_referee`", the defect it pinned having been fixed.',
        'test_current_behaviour_under_multi_currency_a_riyal_top_up_is_stored_as_though_the_riyals_were_dollars' => 'axis-e:435 records the name the pin had before the top-up was refused rather than mis-stored; the method is now ATopUpCreditsWhatWasPaidTest::test_under_multi_currency_a_riyal_top_up_is_refused_rather_than_stored_as_though_the_riyals_were_dollars; corrected 2026-12-08.',
        'test_a_provider_that_names_no_country_writes_none' => 'axis-h:44 and axis-h:209 say of it that "one EXISTING test was repointed, not weakened", and name where its coverage went: ::test_a_city_whose_region_names_no_country_falls_back_to_the_platforms_own.',
        'test_no_scheduled_command_asks_whether_its_market_is_paused' => 'axis-m:513 and axis-m:902 quote this name to say the claim it carried was FALSE and was withdrawn ("was GREEN on a FALSE claim"); the tree holds ::test_no_scheduled_command_takes_a_market_option_yet.',
        'test_the_scan_knows_a_dialling_code_from_a_random_number' => 'axis-m:925 keeps the name and the figure its citation used and names the four cases of NoSaudiLiteralReachesAKuwaitiOrderTest that hold the verdict instead; corrected 2026-12-08.',
        'test_the_register_speaks_only_for_the_tables_this_repositorys_migrations_create' => 'axis-a:230 keeps the name of the boundary its earlier measurements describe; the boundary was lifted on 2026-12-23 and ::test_every_table_a_model_or_a_query_names_has_a_recorded_owner stands in its place.',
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

    /**
     * The same rule one level down, where the trackers cite most of their evidence: the test METHOD.
     *
     * 1,277 method names are cited on criterion lines. When this was first measured 28 were declared nowhere, and the split matters:
     * SIXTEEN were the card writing a genuine PREFIX of a real method -- a long name shortened in prose, which a reader finds by searching
     * for what is written -- and those are allowed here for that reason. The other TWELVE matched no method at all, every one of them on a
     * `[MET]` row, and reading them found two cards that were wrong about the application and not merely about a name: axis-d:609 said an
     * operator's page still hid a 32-character capture when the constant had been raised four rounds earlier, and axis-e:435 said a
     * multi-currency top-up was stored at the wrong figure when it is now refused outright. A stale name was the only visible symptom of
     * each.
     */
    public function test_every_test_method_a_criterion_names_is_declared_in_this_tree(): void
    {
        $faults = [];
        foreach ($this->trackerFiles() as $file) {
            foreach ($this->unresolvedMethodsIn((string) file_get_contents($file), basename($file)) as $fault) {
                $faults[] = $fault;
            }
        }

        $this->assertSame(
            [],
            $faults,
            "These acceptance criteria name a `test_...` method that no test file declares, and that is not the start of one either.\n"
            . "Open the file the criterion names and correct it to the method that is there -- and read that method, because a renamed test\n"
            . "is often a changed subject. If the criterion means to record a name the tree no longer holds, add it to\n"
            . "METHODS_NAMED_BUT_NOT_IN_THE_TREE with the name that replaced it:\n  "
            . implode("\n  ", $faults),
        );
    }

    /** Every exception is a statement about today's tree, so one that has come true must be deleted rather than left standing. */
    public function test_the_method_list_holds_no_name_that_is_now_in_the_tree(): void
    {
        $written = array_values(array_filter(
            array_keys(self::METHODS_NAMED_BUT_NOT_IN_THE_TREE),
            fn (string $name): bool => isset($this->testMethods()[$name]),
        ));

        $this->assertSame([], $written, 'these method names are listed as not being in the tree and now are: ' . implode(', ', $written));
    }

    public function test_the_method_scan_fires_on_the_shape_it_describes_and_on_no_other(): void
    {
        $this->assertCount(
            1,
            $this->unresolvedMethodsIn('  - [MET] Something proved (::test_nothing_anywhere_declares_this_one_at_all)', 'axis-planted.md'),
            'a criterion naming a method no file declares is not reported, which is the whole of this half',
        );
        $this->assertCount(
            1,
            $this->unresolvedMethodsIn('  - [CODED] Something built (::test_nothing_anywhere_declares_this_one_at_all)', 'axis-planted.md'),
            'a CODED criterion is not read for method names',
        );

        $this->assertSame(
            [],
            $this->unresolvedMethodsIn('  - [MET] Proved (::test_every_test_method_a_criterion_names_is_declared_in_this_tree)', 'axis-planted.md'),
            'a method that IS declared is reported',
        );
        // The card writes `::test_every_test_method_a_criterion_names` and stops: a reader searching for exactly that finds the method,
        // so a shortened name is not a citation anybody is lost by.
        $this->assertSame(
            [],
            $this->unresolvedMethodsIn('  - [MET] Proved (::test_every_test_method_a_criterion_names ...)', 'axis-planted.md'),
            'a cited PREFIX of a real method is reported, and sixteen of the trackers\' citations are exactly that',
        );
        $this->assertSame(
            [],
            $this->unresolvedMethodsIn('  - [MET] Proved (::test_a_provider_that_names_no_country_writes_none, repointed)', 'axis-planted.md'),
            'a name the reason list excuses is reported',
        );
        $this->assertSame(
            [],
            $this->unresolvedMethodsIn('- **(10) Next coding task.** Write ::test_nothing_anywhere_declares_this_one_at_all', 'axis-planted.md'),
            'a method proposed outside an acceptance criterion is reported, which is what section (10) is for',
        );
        $this->assertSame(
            [],
            $this->unresolvedMethodsIn('  - [MET] Proved (test_short)', 'axis-planted.md'),
            'a name too short to be one of this repository\'s sentence-length test names is reported as a citation',
        );
    }

    /** A guard over a file format is worth what it still reads: a tracker whose criteria stopped being found would pass for ever. */
    public function test_the_criteria_are_really_being_read(): void
    {
        $criteria = 0;
        $naming = 0;
        $namingMethods = 0;
        foreach ($this->trackerFiles() as $file) {
            foreach ($this->criterionLinesOf((string) file_get_contents($file)) as $line) {
                $criteria++;
                $naming += $this->namesIn($line['text']) === [] ? 0 : 1;
                $namingMethods += $this->methodNamesIn($line['text']) === [] ? 0 : 1;
            }
        }

        $this->assertGreaterThan(1_500, $criteria, 'far fewer criteria were read than the 1,769 of 2026-12-08: the criterion row has probably changed shape');
        $this->assertGreaterThan(500, $naming, 'criteria are being found but no test name is being read out of any of them');
        $this->assertGreaterThan(300, $namingMethods, 'criteria are being found but no `test_...` method name is being read out of any of them, so the method half would pass on nothing');
        $this->assertGreaterThan(10_000, count($this->testMethods()), 'far fewer test methods were found than the 16,258 of 2026-12-08, so every citation would read as a fault or none would');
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

    /**
     * The scope of this guard is narrow on purpose, so no other instrument may cite it for a scope it does not read.
     *
     * `docs/gcc/tools/map_tests_to_ci_jobs.php` collects every `<Something>Test` token in a whole axis file -- 1,134 names, of which 79
     * are in no file -- and its docblock used to say of them that "Every one of them names a test class that IS in the tree (held by
     * `EveryTestACriterionNamesIsInTheTreeTest`)". That is true of the 105 criteria the tool is about and false of what the tool
     * collects, and a reader of its JSON could not tell a criterion's missing evidence from a card's plan for one. Measured
     * 2026-12-13: of the 79, exactly TWO are named on a criterion row, and both are the two entries in
     * {@see NAMED_BUT_NOT_IN_THE_TREE}; the other 77 are prose proposals. The tool now reports the two groups under separate keys.
     */
    public function test_the_job_mapper_does_not_cite_this_guard_for_names_it_never_reads(): void
    {
        $mapper = (string) file_get_contents($this->root() . '/docs/gcc/tools/map_tests_to_ci_jobs.php');

        $this->assertStringNotContainsString(
            'Every one of them names a test class that IS in the tree',
            $mapper,
            'the mapper claims this guard covers every name it collects, and this guard reads only criterion rows',
        );
        $this->assertStringContainsString('names_an_acceptance_criterion_cites_that_are_in_no_file', $mapper);
        $this->assertStringContainsString('names_only_a_cards_prose_proposes_and_that_are_in_no_file', $mapper);
        $this->assertStringNotContainsString(
            'classes_the_tracker_names_that_are_not_in_the_tree',
            $mapper,
            'the one undivided key is back, so the 77 proposals are mixed in with a criterion\'s missing evidence again',
        );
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

    /** @return list<string> one entry per unresolved method name, as `file:line  NAME` */
    private function unresolvedMethodsIn(string $text, string $file): array
    {
        $declared = $this->testMethods();
        $faults = [];
        foreach ($this->criterionLinesOf($text) as $line) {
            foreach ($this->methodNamesIn($line['text']) as $name) {
                if (isset($declared[$name]) || isset(self::METHODS_NAMED_BUT_NOT_IN_THE_TREE[$name])) {
                    continue;
                }

                // A card that shortened a long name wrote a prefix of a real method, and a reader searching for what is written finds it.
                foreach ($declared as $method => $ignored) {
                    if (str_starts_with($method, $name)) {
                        continue 2;
                    }
                }

                $faults[] = $file . ':' . $line['number'] . '  ' . $name;
            }
        }

        return $faults;
    }

    /**
     * @return list<string> the distinct method names one line names
     *
     * Ten characters after `test_`, because this repository's tests are named in sentences and a short name is as likely to be prose
     * about a test as a citation of one.
     */
    private function methodNamesIn(string $line): array
    {
        preg_match_all('/\b(test_[a-z0-9_]{10,})\b/', $line, $names);

        return array_values(array_unique($names[1]));
    }

    /**
     * Every test method this repository declares, by name.
     *
     * @return array<string, true>
     */
    private function testMethods(): array
    {
        static $methods = null;
        if ($methods !== null) {
            return $methods;
        }

        $methods = [];
        /** @var iterable<SplFileInfo> $iterator */
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root() . '/tests', FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $entry) {
            if (!$entry->isFile() || !str_ends_with($entry->getFilename(), '.php')) {
                continue;
            }

            preg_match_all('/function\s+(test_[A-Za-z0-9_]+)/', (string) file_get_contents($entry->getPathname()), $found);
            foreach ($found[1] as $name) {
                $methods[$name] = true;
            }
        }

        return $methods;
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
