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

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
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

        $this->assertStringNotContainsString(
            'docs/gcc/tools' . "\n",
            $named['output'],
            'a file something DOES name must not be widened to its directory, which would bury the answer in its neighbours',
        );
    }

    public function test_a_change_of_a_kind_no_test_reads_says_so_rather_than_printing_an_empty_answer(): void
    {
        $answer = $this->net('composer.lock', 'tests/Unit/Ci/TheLocalTestNetFindsWhatNamesAChangeTest.php');

        $this->assertSame(0, $answer['status'], $answer['output']);
        $this->assertStringContainsString(
            'outside tests/ to look up',
            $answer['output'],
            "a change the net reads nothing of has nothing to look up and the net has to say that:\n" . $answer['output'],
        );
    }
}
