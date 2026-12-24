<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The net run before a commit answers for the two shapes a change has, and never answers "nothing" when something names the file.
 *
 * `docs/gcc/tools/which_tests_name.php` exists because a push went red for running a narrower set of directories than the change
 * touched. It is a suggestion and not a gate -- a test can exercise code without naming it -- so what is held here is not its
 * completeness but that it still answers at all: a silently broken net is worse than no net, because its empty answer reads as "no test
 * covers this" and that is the answer a session acts on.
 *
 * Two shapes, because the net looks up two different things. A file that DECLARES a class is looked up by that name, which also catches a
 * test naming its path (the path contains the class name). A file that declares none -- the generators under `docs/gcc/tools/`, which are
 * scripts of plain functions -- is looked up by its path, and before that was added the net answered "no test file names any of them" for
 * a changed generator that `MigrationRegisterIsCompleteTest` holds the path of and runs.
 *
 * And a third shape, the one neither lookup can reach: a guard that RUNS A GENERATOR. `MigrationRegisterIsCompleteTest` names the
 * generator and the register it writes and nothing else, while the generator walks all of `tests/` and counts, per migration, the test
 * files naming what it made -- so a new test file can move the register and turn that guard red, and a new test file is exactly what the
 * net does not look up. `ExecutiveAssessmentIsCurrentTest` is
 * the same shape one hop out: it names `refresh_executive_assessment.php`, which runs the counter, which counts `docs/gcc/tracker`. Both
 * went red on `4df28848` for a commit whose net list held 416 files and neither of them. So the net resolves the trees each generator
 * reads and selects the generator whose tree holds a changed file, closing over the generators because one script runs another.
 *
 * And three KINDS, because for a while it read only `.php`. The guards of this programme read data and documents as much as they read
 * code: `.github/workflows/ci.yml` is named by seventeen test files, `docs/gcc/table-ownership.json` by five, `docs/gcc/STATUS.md` by the
 * guard that fails when it describes a world that has moved on. A session that changed one of those and asked the net was told there was
 * nothing to look up -- the same empty answer, from the same instrument, for the files this programme most often changes.
 */
class TheLocalTestNetFindsWhatNamesAChangeTest extends TestCase
{
    private const NET = 'docs/gcc/tools/which_tests_name.php';

    /** A class this repository has whose tests live in one directory, used as the net's known-good answer. */
    private const A_CLASS_WITH_TESTS = 'app/Services/Marketing/MarketingConsentGate.php';

    /** A generator that declares no class and that a test holds the path of. */
    private const A_SCRIPT_WITH_A_TEST = 'docs/gcc/tools/build_migration_register.php';

    /** A register this programme generates, read by five guards and dropped by the net while it read only `.php`. */
    private const A_GENERATED_REGISTER = 'docs/gcc/table-ownership.json';

    /** The workflow the CI guards read, named by seventeen test files and dropped for the same reason. */
    private const THE_WORKFLOW = '.github/workflows/ci.yml';

    /** The directory the criterion guards read, which is how a changed card is named at all. */
    private const THE_TRACKER_DIRECTORY = 'docs/gcc/tracker';

    /** A controller a helper trait under `tests/Support` names, which is how a support file reached the printed command at all. */
    private const A_CLASS_A_HELPER_NAMES = 'app/Http/Controllers/RestAPI/v3/seller/ProductController.php';

    /** That helper: a trait the seller-API tests `use`, and not a test class phpunit can run. */
    private const THE_HELPER = 'tests/Support/CallsSellerProductApi.php';

    /** The guard the register's generator can move: it names the generator, and the generator walks every file under `tests/`. */
    private const THE_REGISTERS_GUARD = 'tests/Unit/Ci/MigrationRegisterIsCompleteTest.php';

    /** The guard two hops out: it names the refresh tool, which runs the counter, which counts the tracker. */
    private const THE_ASSESSMENTS_GUARD = 'tests/Unit/Ci/ExecutiveAssessmentIsCurrentTest.php';

    /** The directory the generators live in: a needle now, and the one whose neighbours measure whether widening to a tree is safe. */
    private const THE_TOOL_DIRECTORY = 'docs/gcc/tools';

    /** A guard that holds the path of a SIBLING tool in that directory and says nothing about the directory itself. */
    private const A_GUARD_THAT_NAMES_A_SIBLING_TOOL = 'tests/Unit/Ci/EveryUnboundedFigureIsAccountedForTest.php';

    /** A class in a tree two guards name as a path, and that no test names by its own name. */
    private const A_CLASS_IN_A_TREE_GUARDS_NAME = 'app/Services/Catalog/TheLocaleListAProductFormPosts.php';

    /** The tree those guards name. */
    private const THE_TREE_THEY_NAME = 'app/Services/Catalog';

    /** The guard `main` went red on when a class was added to that tree: it names the tree and no class in it. */
    private const THE_STOCK_CENSUS = 'tests/Unit/Storefront/NoSecondStockEngineTest.php';

    /** The other guard of that tree: a `translate()` key on it must have text in en, sa and ae or this goes red. */
    private const THE_OWNED_SURFACE_GUARD = 'tests/Feature/Localization/TranslateDoesNotRewriteALanguageFileTest.php';

    /** A fixture that declares tables, which is what the two census guards below measure. */
    private const A_FIXTURE_THE_CENSUSES_MEASURE = 'tests/Support/BuildsStorefrontAddressSchema.php';

    /** Its ceiling went stale when d42b91cf made six fixtures faithful, and this guard holds `private const TREE = 'tests'`. */
    private const THE_NULLABILITY_CENSUS = 'tests/Unit/Architecture/FixturesKeepProductionsNullabilityTest.php';

    /** The other guard of that tree, which holds the same bare literal. */
    private const THE_INLINE_TABLE_CENSUS = 'tests/Unit/Architecture/InlineTablesDoNotDivergeFurtherFromProductionTest.php';

    /** A class name SEVEN files of this repository declare, so the bare name cannot say which of the seven a test file is about. */
    private const A_NAME_SEVEN_FILES_DECLARE = 'app/Http/Controllers/RestAPI/v2/seller/OrderController.php';

    /** The tail of that path which tells the seven apart, and which the tests of this programme hold as a string. */
    private const THE_PATH_THAT_TELLS_THEM_APART = 'RestAPI/v2/seller/OrderController';

    /** A helper that is reached only THROUGH another helper, and whose own users are a twentieth of the suite. */
    private const A_HELPER_REACHED_THROUGH_ANOTHER = 'tests/Support/BuildsFulfillmentSchema.php';

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * The needles the net resolved, from its `Looked up:` line -- a different claim from what the answer says anywhere.
     *
     * @return list<string>
     */
    private function lookedUpIn(string $output): array
    {
        foreach (explode("\n", $output) as $line) {
            if (str_starts_with($line, 'Looked up: ')) {
                return explode(', ', substr($line, strlen('Looked up: ')));
            }
        }

        return [];
    }

    /**
     * The answer's rows as file => the reasons printed beside it, which is where a needle's REACH is read: `lookedUpIn()` says what was
     * looked up and this says what each lookup caught.
     *
     * @return array<string, list<string>>
     */
    private function reasonsIn(string $output): array
    {
        $rows = [];

        foreach (explode("\n", $output) as $line) {
            if (preg_match('#^(tests/\S+)\s+(\S.*)$#', $line, $m) === 1) {
                $rows[$m[1]] = explode(', ', trim($m[2]));
            }
        }

        return $rows;
    }

    /** @return array{output: string, status: int} */
    private function net(string ...$paths): array
    {
        $command = sprintf(
            'cd %s && %s %s %s 2>&1',
            escapeshellarg($this->repositoryRoot()),
            escapeshellarg(PHP_BINARY),
            escapeshellarg(self::NET),
            implode(' ', array_map(callback: static fn (string $path): string => escapeshellarg($path), array: $paths)),
        );

        exec($command, $output, $status);

        return ['output' => implode("\n", $output), 'status' => $status];
    }

    /** How many test files the suite holds, which is the number an answer must stay well under to be an answer at all. */
    private function suiteSize(): int
    {
        $files = [];
        exec(sprintf('cd %s && find tests -name %s', escapeshellarg($this->repositoryRoot()), escapeshellarg('*Test.php')), $files);

        return count($files);
    }

    public function test_a_changed_class_is_answered_with_the_tests_that_name_it(): void
    {
        $this->assertFileExists($this->repositoryRoot() . '/' . self::A_CLASS_WITH_TESTS, self::A_CLASS_WITH_TESTS . ' is this case\'s known-good input');

        $answer = $this->net(self::A_CLASS_WITH_TESTS);

        $this->assertSame(0, $answer['status'], "the net is a suggestion and exits 0:\n" . $answer['output']);
        $this->assertStringContainsString('MarketingConsentGate', $answer['output'], "the net looked up nothing for a class file:\n" . $answer['output']);
        $this->assertStringContainsString(
            'tests/Feature/Marketing/',
            $answer['output'],
            "the consent gate is named by the marketing tests and the net did not find them:\n" . $answer['output'],
        );
        $this->assertStringContainsString('./vendor/bin/phpunit ', $answer['output'], 'the net prints the command to run, which is the point of it');
    }

    /**
     * The fourth shape: a guard that names the TREE a changed file is in, and nothing in it.
     *
     * `NoSecondStockEngineTest` holds `app/Services/Storefront` and `app/Services/Catalog` and asks which files of those trees name
     * the stock figure at all. It names no class, so the class lookup cannot reach it; and the directory fallback cannot either,
     * because that fires only for a file nothing names, and a service of this programme is named by its own tests. So when
     * `TheVariantsASellerFormPosts` was added to that tree, the net's answer held neither it nor the second guard of the same tree,
     * and the census went red in CI on `75cf9f0d` -- in all seven required test jobs, each with that one failure, on a head that
     * then merged.
     *
     * The input here is a class of the same tree that neither guard names, so what is under test is the tree and not the class name.
     * (This file itself holds the path, as the case's input; that reaches this file and neither of the two guards, which is the point.)
     * The second guard is asserted as well as the first, because it is the one a reader most needs: a `translate()` key added to a
     * class of this tree must have text in en, sa and ae, and nothing but this answer says so.
     */
    public function test_a_changed_class_reaches_the_guards_that_name_only_the_tree_it_is_in(): void
    {
        $this->assertFileExists($this->repositoryRoot() . '/' . self::A_CLASS_IN_A_TREE_GUARDS_NAME, self::A_CLASS_IN_A_TREE_GUARDS_NAME . ' is this case\'s input');
        $this->assertSame(
            [],
            glob($this->repositoryRoot() . '/tests/**/*' . basename(self::A_CLASS_IN_A_TREE_GUARDS_NAME, '.php') . '*') ?: [],
            'this case needs an input no test file is named after, so that the tree and not the class name is what reaches the guards',
        );

        $answer = $this->net(self::A_CLASS_IN_A_TREE_GUARDS_NAME);

        $this->assertStringContainsString(
            self::THE_STOCK_CENSUS,
            $answer['output'],
            "the stock census names the tree this class is in and the net did not reach it:\n" . $answer['output'],
        );
        $this->assertStringContainsString(
            self::THE_OWNED_SURFACE_GUARD,
            $answer['output'],
            "the owned-surface guard names the same tree and the net did not reach it:\n" . $answer['output'],
        );
        $this->assertContains(
            self::THE_TREE_THEY_NAME,
            $this->lookedUpIn($answer['output']),
            "the tree itself is what reaches those guards, so the net looked it up:\n" . $answer['output'],
        );
    }

    public function test_a_changed_script_that_declares_no_class_is_looked_up_by_its_path(): void
    {
        $answer = $this->net(self::A_SCRIPT_WITH_A_TEST);

        $this->assertSame(0, $answer['status'], $answer['output']);
        $this->assertStringContainsString(
            'MigrationRegisterIsCompleteTest',
            $answer['output'],
            self::A_SCRIPT_WITH_A_TEST . " is named by a test that holds its path, and the net answered without it:\n" . $answer['output'],
        );
        $this->assertStringNotContainsString(
            'No test file names any of them',
            $answer['output'],
            'the net said nothing names a file that something does name, which is the answer a session wrongly acts on',
        );
    }

    /**
     * A register this programme generates and the workflow its CI guards read are looked up like anything else. Both are asserted against
     * a named guard rather than against a count, so the case says which answer was missing before: the ownership register is read by
     * `TableOwnershipTest` and the workflow by the job-coverage guards, and the net used to answer neither.
     */
    public function test_a_changed_register_and_a_changed_workflow_are_answered_with_the_guards_that_read_them(): void
    {
        $answer = $this->net(self::A_GENERATED_REGISTER, self::THE_WORKFLOW);

        $this->assertSame(0, $answer['status'], $answer['output']);
        $this->assertStringContainsString(
            'TableOwnershipTest',
            $answer['output'],
            self::A_GENERATED_REGISTER . " is read by the ownership guard and the net answered without it:\n" . $answer['output'],
        );
        $this->assertStringContainsString(
            'CiEveryTestDirectoryRunsOnARealEngineTest',
            $answer['output'],
            self::THE_WORKFLOW . " is read by the engine-coverage guard and the net answered without it:\n" . $answer['output'],
        );
        $this->assertStringNotContainsString('outside tests/ to look up', $answer['output'], 'the net dropped both files as nothing to look up');
    }

    /**
     * A guard over a SET of files names the set and not one of them, so a file NOTHING names falls back to its directory, looked up as
     * plain text. A tracker card is named by no test under its own path while the criterion guards read `docs/gcc/tracker` and would go
     * red for it. The other lookup of a directory -- the quoted one that runs for every change, named or not -- is the case below.
     */
    public function test_a_file_nothing_names_falls_back_to_its_directory(): void
    {
        // A card that exists is named by SOMETHING -- if only by the case that uses it as an example -- so the input is made here and
        // removed again: a file in the tracker directory that nothing in the tree can be naming.
        $card = self::THE_TRACKER_DIRECTORY . '/axis-z-a-card-no-test-names.md';
        $written = $this->repositoryRoot() . '/' . $card;
        file_put_contents($written, "- **(9) Acceptance criteria.**\n  - [MISSING] Nothing names this file.\n");

        try {
            $answer = $this->net($card);

            $this->assertSame(0, $answer['status'], $answer['output']);
            $this->assertStringContainsString(
                self::THE_TRACKER_DIRECTORY . "\n",
                $answer['output'],
                "the net looked a nameless file up by its path alone and never fell back to its directory:\n" . $answer['output'],
            );
            $this->assertStringContainsString(
                'EveryTestACriterionNamesIsInTheTreeTest',
                $answer['output'],
                "the criterion guard reads the tracker directory and the net answered without it:\n" . $answer['output'],
            );
        } finally {
            @unlink($written);
        }
    }

    /**
     * Every change is ALSO looked up by the directories above it, whether or not something names the file -- because a guard over a tree
     * names the tree and no file in it, which is the shape that left `app/Services/Catalog` unreachable and let the stock census go red on
     * `main` for a class the net had said nothing was watching.
     *
     * What keeps that widening from answering with the directory's every neighbour is that the lookup is for a QUOTED path and not for the
     * text: measured 2026-12-13, `docs/gcc/tools` is held quoted by 2 test files and appears as text in 26, and the answer for a generator
     * in it carries the directory as a reason on exactly those 2 -- the other 11 rows are there for reasons of their own. Read as text the
     * same directory selects 26, and seven representative changed paths selected 33 to 142 files each, which is the unusable answer the
     * case above describes.
     */
    public function test_the_directories_above_a_change_reach_only_the_guards_that_name_them_as_paths(): void
    {
        $named = $this->net(self::A_SCRIPT_WITH_A_TEST);

        $this->assertContains(
            self::THE_TOOL_DIRECTORY,
            $this->lookedUpIn($named['output']),
            "a changed file's own directory is looked up, so a guard that names only the tree is reached:\n" . $named['output'],
        );

        foreach ($this->reasonsIn($named['output']) as $file => $reasons) {
            if (!in_array(self::THE_TOOL_DIRECTORY, $reasons, true)) {
                continue;
            }

            $this->assertMatchesRegularExpression(
                '#[\'"]' . preg_quote(self::THE_TOOL_DIRECTORY, '#') . '/?[\'"]#',
                (string) file_get_contents($this->repositoryRoot() . '/' . $file),
                $file . ' was reached through ' . self::THE_TOOL_DIRECTORY . ' while holding no quoted path of that directory, so the '
                    . "tree lookup is reading prose and the answer to any change in a tree is that tree's every neighbour",
            );
        }

        // The closing quote is the whole of the teeth, and a sibling file is what proves it bites: this guard holds a path to one TOOL in
        // the directory and claims nothing about the directory, so a change to another tool beside it must not reach it.
        $this->assertStringContainsString(
            self::THE_TOOL_DIRECTORY,
            (string) file_get_contents($this->repositoryRoot() . '/' . self::A_GUARD_THAT_NAMES_A_SIBLING_TOOL),
            self::A_GUARD_THAT_NAMES_A_SIBLING_TOOL . ' no longer names anything in ' . self::THE_TOOL_DIRECTORY . ', so it cannot witness '
                . 'the anchor; name another guard that holds a path to one file in that directory',
        );
        $this->assertNotContains(
            self::THE_TOOL_DIRECTORY,
            $this->reasonsIn($named['output'])[self::A_GUARD_THAT_NAMES_A_SIBLING_TOOL] ?? [],
            'a guard that names a SIBLING file in the changed file\'s directory was reached as though it had named the directory',
        );
    }

    /**
     * The documents of this programme are English, and the net reads them. For one pass the declaration pattern was applied to every
     * looked-up file, not only to PHP: `docs/gcc/EXECUTION_STATE.md` says "trait set, every creation `hasTable`-guarded", which the
     * pattern read as a declaration of a type called `set` -- a word 1,446 of this repository's test files contain somewhere -- so the
     * net's answer to a changed document was every directory in the suite. That is worse than the empty answer it was built to stop: a
     * session runs it, waits, and learns nothing, while believing it asked.
     *
     * The teeth are the shape of the needles: a file that is not PHP is looked up by its PATH, so every needle a document contributes
     * has a `/` in it. Applying the pattern to this case's document again puts the bare word `set` in that list.
     */
    public function test_a_documents_prose_is_never_read_as_a_type_declaration(): void
    {
        $document = self::THE_TRACKER_DIRECTORY . '/axis-z-prose-that-reads-like-code.md';
        $written = $this->repositoryRoot() . '/' . $document;
        // Wrapped exactly as the record that caused this: the prose runs on past a line end, so the line BEGINS with the keyword, which
        // is the only position the declaration pattern looks at. A fixture that keeps `trait` mid-line proves nothing -- the first draft
        // of this case did, and the mutation below stayed green.
        file_put_contents(
            $written,
            "- [MET] The 34 creations this migration makes are a\n  trait set, every creation `hasTable`-guarded.\n",
        );

        try {
            $answer = $this->net($document);

            $this->assertSame(0, $answer['status'], $answer['output']);

            $lookedUp = '';

            foreach (explode("\n", $answer['output']) as $line) {
                if (str_starts_with($line, 'Looked up: ')) {
                    $lookedUp = substr($line, strlen('Looked up: '));
                }
            }

            $this->assertNotSame('', $lookedUp, "the net printed no 'Looked up' line:\n" . $answer['output']);

            foreach (explode(', ', $lookedUp) as $needle) {
                $this->assertStringContainsString(
                    '/',
                    $needle,
                    "the net looked up the bare word '{$needle}', read out of a document's prose as a type name; a word like that is in "
                        . 'hundreds of test files and the answer becomes the whole suite',
                );
            }

            $this->assertStringContainsString(
                $document,
                $lookedUp,
                "a document is looked up by its path and this one was not:\n" . $answer['output'],
            );
        } finally {
            @unlink($written);
        }
    }

    /**
     * `composer.lock` alone, where this case used to pass a test file beside it. A test file is no longer a kind the net reads nothing
     * of: it is not looked up for a name, as it never was, but it lies in a tree the register's generator reads, so the change is
     * answered with that generator's guard. The case below this one is that shape; this one keeps the claim it was written for, which
     * needs an input nothing at all reads.
     */
    public function test_a_change_of_a_kind_no_test_reads_says_so_rather_than_printing_an_empty_answer(): void
    {
        $answer = $this->net('composer.lock');

        $this->assertSame(0, $answer['status'], $answer['output']);
        $this->assertStringContainsString(
            'outside tests/ to look up',
            $answer['output'],
            "a change the net reads nothing of has nothing to look up and the net has to say that:\n" . $answer['output'],
        );
    }

    /**
     * The printed command must be runnable AS PRINTED, which for a while it was not.
     *
     * The net's grep covers all of `tests/`, so a helper -- a trait or a scanner under `tests/Support` -- could be printed beside the
     * test classes. Handing one to phpunit is not a slow run or a red run: phpunit answers `Class X cannot be found in ...`, runs ZERO
     * tests, and EXITS 0. On 2026-12-12 a net built this way printed eighty files, nine of them support files, and the run ended in
     * seconds having executed nothing while reporting success. A session that reads the exit code records that as a green net, which is
     * the one failure that turns this instrument into a liability.
     *
     * So this asserts the property that makes the command safe rather than the absence of one path: every token of the file command is
     * a file that exists and ends in `Test.php`.
     */
    public function test_every_file_of_the_printed_command_is_a_test_class_phpunit_can_run(): void
    {
        $answer = $this->net(self::A_CLASS_A_HELPER_NAMES);

        $this->assertSame(0, $answer['status'], $answer['output']);

        $commands = [];

        foreach (explode("\n", $answer['output']) as $line) {
            if (str_starts_with(trim($line), './vendor/bin/phpunit ')) {
                $commands[] = trim($line);
            }
        }

        $this->assertNotEmpty($commands, "the net printed no command to run:\n" . $answer['output']);

        $fileCommand = null;

        foreach ($commands as $command) {
            if (str_contains($command, '.php')) {
                $fileCommand = $command;
            }
        }

        $this->assertNotNull($fileCommand, "the net printed no FILE command, which is the list a session runs:\n" . $answer['output']);

        $paths = preg_split('/\s+/', (string) preg_replace('#^\./vendor/bin/phpunit\s+#', '', $fileCommand)) ?: [];

        $this->assertNotEmpty($paths, 'the file command named no files');

        foreach ($paths as $path) {
            $this->assertStringEndsWith(
                'Test.php',
                $path,
                $path . ' is in the command a session runs and is not a test class; phpunit answers "Class ... cannot be found", '
                    . 'runs nothing, and exits 0',
            );
            $this->assertFileExists($this->repositoryRoot() . '/' . $path, $path . ' is in the printed command and is not in the tree');
        }
    }

    /**
     * A helper's signal is kept, not dropped.
     *
     * Removing the support files from the answer would have been the short fix and would have thrown away something real: a trait that
     * names a changed class is named in turn by the tests that `use` it, and those are the tests that exercise the change through it.
     * `CallsSellerProductApi` names the seller product controller and four test files name the trait. So the helper is looked up by its
     * own declared name, replaced by those four, and reported separately with a count -- the reader can see the path the signal took,
     * and the runnable list holds only things that run.
     */
    public function test_a_helper_that_names_the_change_is_replaced_by_the_tests_that_name_the_helper(): void
    {
        $answer = $this->net(self::A_CLASS_A_HELPER_NAMES);

        $this->assertStringContainsString(
            'Through a helper',
            $answer['output'],
            self::THE_HELPER . " names the changed controller and the net reported no helper at all:\n" . $answer['output'],
        );
        $this->assertStringContainsString(
            self::THE_HELPER,
            $answer['output'],
            "the helper that carried the signal is not named in the answer, so a reader cannot see where it came from:\n" . $answer['output'],
        );

        $usersOfTheHelper = [];
        exec(
            sprintf(
                'cd %s && grep -rl --include=*Test.php %s tests 2>/dev/null',
                escapeshellarg($this->repositoryRoot()),
                escapeshellarg('CallsSellerProductApi'),
            ),
            $usersOfTheHelper,
        );

        $this->assertNotEmpty($usersOfTheHelper, 'this case needs at least one test file that uses the helper trait');

        // Without this the case passed on an answer that held EVERY test file, which contains the helper's users the way a haystack
        // contains a needle. Measured on 2026-12-17: this input answered 1,560 rows, the whole suite, and the assertions below were true
        // of it -- so the one guard over the expansion was green while the expansion had stopped discriminating altogether.
        $this->assertLessThan(
            intdiv($this->suiteSize(), 2),
            count($this->reasonsIn($answer['output'])),
            "the answer holds more than half the suite, so every assertion about which files it holds is true by inclusion:\n"
                . substr($answer['output'], 0, 2000),
        );

        foreach ($usersOfTheHelper as $file) {
            $this->assertStringContainsString(
                (string) $file,
                $answer['output'],
                $file . " uses the helper that names the change and the net did not fold it in:\n" . $answer['output'],
            );
        }
    }

    /**
     * One hop of helper evidence, and every further hop reported rather than followed.
     *
     * The argument for expanding a helper at all is one hop long: a trait that names a changed class is named in turn by the tests that
     * `use` it, and those tests exercise the change through it. The loop that does the expanding was unbounded, for a different reason --
     * one helper's expansion can name another, which put it back in the table after its own turn had passed and left an unrunnable file in
     * the printed command -- and the sweep at the end of the loop already answers that. Following the chain further is sound and useless:
     * it ends at `tests/TestCase.php`, which every test in this suite extends, so the answer becomes the suite.
     *
     * Measured on 2026-12-17 for this input, whose change is one seller API controller: unbounded 1,560 rows, three hops 438, two hops
     * 206, one hop 113. The chain the tool printed for `tests/Feature/Accounting/AdminOdooScreensTest.php` was
     * `tests/TestCase.php (BuildsAdminEmployees.php (BuildsFulfillmentSchema.php (GrantsSellerMarkets.php (OrderController))))` -- four
     * hops from an order controller to an Odoo screen, and the first of them is a sentence in a docblock.
     */
    public function test_the_helper_chain_is_followed_one_hop_and_the_rest_is_reported(): void
    {
        $answer = $this->net(self::A_NAME_SEVEN_FILES_DECLARE);

        $this->assertSame(0, $answer['status'], $answer['output']);

        $this->assertLessThan(
            intdiv($this->suiteSize(), 2),
            count($this->reasonsIn($answer['output'])),
            "the net answered a one-controller change with more than half the suite, which is not an answer:\n"
                . substr($answer['output'], 0, 2000),
        );

        $this->assertDoesNotMatchRegularExpression(
            '/\.php \([^)]*\.php \(/',
            $answer['output'],
            "a row was selected through a helper that was itself selected through a helper, which is the closure that ends at the base "
                . "class every test extends:\n" . substr($answer['output'], 0, 2000),
        );

        $this->assertStringContainsString(
            'Not followed',
            $answer['output'],
            "the net stopped following a chain and said nothing, so a reader cannot follow it by hand:\n"
                . substr($answer['output'], 0, 2000),
        );

        $this->assertStringContainsString(
            self::A_HELPER_REACHED_THROUGH_ANOTHER,
            $answer['output'],
            self::A_HELPER_REACHED_THROUGH_ANOTHER . " is reached through another helper and the net neither followed it nor named it:\n"
                . substr($answer['output'], 0, 2000),
        );
    }

    /**
     * A class name several files declare is ambiguous, and the net says so and looks up the path that tells them apart.
     *
     * `OrderController` is declared by seven files of this repository and `ProductController` by seven more, so a test file that holds the
     * bare word may be about any of them -- and the net reported all 76 of them for a change to one. The tests of this programme name the
     * one they mean by its path, in a string or in a namespace, which is the needle that answers precisely: measured on 2026-12-17,
     * `RestAPI/v2/seller/OrderController` selects 12 test files and `RestAPI/v3/seller/ProductController` 26.
     */
    public function test_a_class_name_several_files_declare_is_also_looked_up_by_the_path_that_tells_them_apart(): void
    {
        $answer = $this->net(self::A_NAME_SEVEN_FILES_DECLARE);

        $declarers = [];
        exec(
            sprintf(
                'cd %s && grep -rlE --include=*.php %s app Modules 2>/dev/null',
                escapeshellarg($this->repositoryRoot()),
                escapeshellarg('^\s*(final\s+|abstract\s+|readonly\s+)*class\s+OrderController\b'),
            ),
            $declarers,
        );

        $this->assertGreaterThan(1, count($declarers), 'this case needs a class name that more than one file declares');

        $this->assertStringContainsString(
            'declared by ' . count($declarers) . ' files',
            $answer['output'],
            "the net looked a name up that several files declare and did not say which:\n" . substr($answer['output'], 0, 2000),
        );

        $this->assertContains(
            self::THE_PATH_THAT_TELLS_THEM_APART,
            $this->lookedUpIn($answer['output']),
            "the path that tells the declarers apart was not looked up, so the answer cannot say which of them a test is about:\n"
                . substr($answer['output'], 0, 2000),
        );

        $namers = [];
        exec(
            sprintf(
                'cd %s && grep -rlE --include=*Test.php %s tests 2>/dev/null',
                escapeshellarg($this->repositoryRoot()),
                escapeshellarg(str_replace('/', '[\\/]', self::THE_PATH_THAT_TELLS_THEM_APART)),
            ),
            $namers,
        );

        $this->assertNotEmpty($namers, 'this case needs at least one test file that names the controller by its path');

        foreach ($namers as $file) {
            $this->assertStringContainsString(
                (string) $file,
                $answer['output'],
                $file . " names the changed controller by the path that tells it from its six namesakes, and the net left it out:\n"
                    . substr($answer['output'], 0, 2000),
            );
        }
    }

    /** The net says out loud what an exit code cannot: a phpunit run with no `Tests:` line executed nothing. */
    /**
     * A change that is nothing but a new test file used to be answered `No changed ... files outside tests/ to look up`, and exit 0 --
     * while the register's generator reads every file under `tests/` and a new test file there can move the register, which is a guard
     * going red for a change the net said it had nothing to say about. The input is this file, which exists whenever the case runs.
     */
    public function test_a_change_that_is_only_a_test_file_is_answered_with_the_guards_whose_generator_reads_tests(): void
    {
        $answer = $this->net('tests/Unit/Ci/' . basename(__FILE__));

        $this->assertSame(0, $answer['status'], $answer['output']);
        $this->assertStringNotContainsString(
            'outside tests/ to look up',
            $answer['output'],
            "a new test file can move the migration register, and the net answered that there was nothing to look up:\n" . $answer['output'],
        );
        $this->assertStringContainsString(
            self::THE_REGISTERS_GUARD,
            $answer['output'],
            self::THE_REGISTERS_GUARD . " reads the tree this change is in and the net answered without it:\n" . $answer['output'],
        );
        $this->assertMatchesRegularExpression(
            '/build_migration_register\.php\s+reads tests/',
            $answer['output'],
            "the net selected the guard without saying why, which is what makes a floor readable:\n" . $answer['output'],
        );
    }

    /**
     * Two hops: the assessment's guard names `refresh_executive_assessment.php`, which runs
     * `docs/gcc/audits/2026-11-24-post-merge-assessment/count.php`, which counts `docs/gcc/tracker`. A changed card reaches the guard
     * only if the closure follows the tool a tool runs, so the printed reason is asserted as well as the file.
     */
    public function test_a_changed_card_reaches_the_assessment_guard_through_the_tool_that_tool_runs(): void
    {
        $cards = glob($this->repositoryRoot() . '/' . self::THE_TRACKER_DIRECTORY . '/axis-*.md') ?: [];

        $this->assertNotSame([], $cards, 'the tracker holds no axis card to use as this case\'s input');

        $answer = $this->net(self::THE_TRACKER_DIRECTORY . '/' . basename((string) $cards[0]));

        $this->assertSame(0, $answer['status'], $answer['output']);
        $this->assertStringContainsString(
            self::THE_ASSESSMENTS_GUARD,
            $answer['output'],
            self::THE_ASSESSMENTS_GUARD . " counts the tracker through two tools and the net answered without it:\n" . $answer['output'],
        );
        $this->assertStringContainsString(
            'the tool it runs: docs/gcc/audits/2026-11-24-post-merge-assessment/count.php',
            $answer['output'],
            "the second hop is what reaches that guard, and the net did not say it took it:\n" . $answer['output'],
        );
    }

    /**
     * The guards whose tree is the WHOLE suite, which the slash condition on an ancestor directory hid.
     *
     * `FixturesKeepProductionsNullabilityTest` and `InlineTablesDoNotDivergeFurtherFromProductionTest` each hold
     * `private const TREE = 'tests'` and measure every fixture in it, so a fixture made faithful lowers their census and a fixture made
     * laxer raises it. `tests` is a top-level name, and the ancestor rule left every top-level name out: measured on 2026-12-14, the net's
     * answer for a changed fixture held 12 test files and neither census. d42b91cf made six fixtures faithful, the first guard's ceiling
     * went stale, and CI said so (run 49263289346, job 151562797061) where this tool had not.
     *
     * The teeth are the reason that condition exists, so they are asserted beside the lift: a bare `app` selected 125 test files and is
     * also a config key, a disk name and a role name in this codebase, so a change under `app/` must still not put `app` in the needles.
     */
    public function test_a_changed_fixture_reaches_the_guards_whose_tree_is_the_whole_suite(): void
    {
        $named = $this->net(self::A_FIXTURE_THE_CENSUSES_MEASURE);

        $this->assertContains(
            'tests',
            $this->lookedUpIn($named['output']),
            "the suite's own tree is not looked up, so a guard that measures every fixture in it is reached by nothing:\n"
                . $named['output'],
        );

        foreach ([self::THE_NULLABILITY_CENSUS, self::THE_INLINE_TABLE_CENSUS] as $census) {
            $this->assertContains(
                'tests',
                $this->reasonsIn($named['output'])[$census] ?? [],
                $census . " measures every fixture of the suite and was not reached through the tree it names:\n" . $named['output'],
            );
        }

        $this->assertNotContains(
            'app',
            $this->lookedUpIn($this->net(self::A_CLASS_WITH_TESTS)['output']),
            'the bare top-level `app` is a needle again, which selects 125 test files for any change under app/ because the word is also '
                . 'a config key, a disk name and a role name here',
        );

        /*
         * And the fixture ITSELF stays out of the printed command. Round 25-U put the change's own test files into the answer, and the
         * first thing that tried was a `tests/` prefix with no `Test.php` suffix -- which puts a changed SUPPORT file in the command,
         * where phpunit answers `Class BuildsStorefrontAddressSchema cannot be found`, runs ZERO tests and exits 0. That is the defect
         * of 2026-12-12 reintroduced from the other end, and dropping the suffix check left all seventeen cases green, so nothing held
         * it. This does.
         */
        $this->assertStringNotContainsString(
            self::A_FIXTURE_THE_CENSUSES_MEASURE,
            $this->theFileListCommandIn($named['output']),
            'a changed support file is in the command the net prints, and phpunit answers `cannot be found`, runs nothing and exits 0',
        );
    }

    /** The command a session copies, as opposed to the table it reads: the first printed `phpunit` line that names test files. */
    private function theFileListCommandIn(string $output): string
    {
        foreach (explode("\n", $output) as $line) {
            if (str_contains($line, './vendor/bin/phpunit ') && str_contains($line, 'Test.php')) {
                return $line;
            }
        }

        return '';
    }

    /**
     * The change's own test file is IN the answer, which until round 25-U it never was.
     *
     * Measured that day: the net for `tests/Feature/Catalogue/OnePriceWriteTouchesOneRowTest.php` printed twenty-five test files and
     * not that one, so a session that ran the printed command and nothing else did not run the test it had just written. That is a net
     * narrower than the change, which is the defect this tool exists for, in the one place nobody thought to look -- and the case above
     * shows why it was missed: a change that is only a test file WAS answered, with the three guards whose generators read `tests`, and
     * an answer that is not empty reads as an answer.
     *
     * Both halves are asserted: the file in the table with its reason, and the file inside the phpunit command, because the command is
     * what a session copies and the table is only what it reads.
     */
    public function test_a_changed_test_file_is_in_the_command_the_net_prints(): void
    {
        $answer = $this->net(self::THE_NULLABILITY_CENSUS);

        $this->assertContains(
            'the change itself',
            $this->reasonsIn($answer['output'])[self::THE_NULLABILITY_CENSUS] ?? [],
            "the net does not put a changed test file in its own table:\n" . $answer['output'],
        );

        $printed = $this->theFileListCommandIn($answer['output']);

        $this->assertNotSame('', $printed, "the net printed no file-list command at all:\n" . $answer['output']);
        $this->assertStringContainsString(
            self::THE_NULLABILITY_CENSUS,
            $printed,
            "the command the net prints leaves out the test file the change is:\n" . $printed,
        );
    }

    public function test_the_net_warns_that_an_empty_run_still_exits_zero(): void
    {
        $answer = $this->net(self::A_CLASS_A_HELPER_NAMES);

        $this->assertStringContainsString(
            'Tests:',
            $answer['output'],
            "the net does not warn that a run which prints no `Tests:` line ran nothing:\n" . $answer['output'],
        );
    }
}
