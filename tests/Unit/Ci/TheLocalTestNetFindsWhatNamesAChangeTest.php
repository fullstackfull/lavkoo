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

    /** The directory the generators live in, which the net's own tool globs and must not be mistaken for a needle. */
    private const THE_TOOL_DIRECTORY = 'docs/gcc/tools';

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
     * A guard over a SET of files names the set and not one of them, so a file nothing names falls back to its directory -- and only then.
     * A tracker card is named by no test under its own path while the criterion guards read `docs/gcc/tracker` and would go red for it.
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

        $named = $this->net(self::A_SCRIPT_WITH_A_TEST);

        // Against the needle LIST and not the text of the answer, because the claim is that the directory is not a needle -- while the
        // needles of this very case are files inside that directory, and the generator pass prints `reads docs/gcc/tools` for the net's
        // own tool, which globs it. A search of either as text answers yes to all three.
        $this->assertNotContains(
            self::THE_TOOL_DIRECTORY,
            $this->lookedUpIn($named['output']),
            'a file something DOES name must not be widened to its directory, which would bury the answer in its neighbours',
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

        foreach ($usersOfTheHelper as $file) {
            $this->assertStringContainsString(
                (string) $file,
                $answer['output'],
                $file . " uses the helper that names the change and the net did not fold it in:\n" . $answer['output'],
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
