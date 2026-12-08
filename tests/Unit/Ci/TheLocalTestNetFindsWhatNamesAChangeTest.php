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
 */
class TheLocalTestNetFindsWhatNamesAChangeTest extends TestCase
{
    private const NET = 'docs/gcc/tools/which_tests_name.php';

    /** A class this repository has whose tests live in one directory, used as the net's known-good answer. */
    private const A_CLASS_WITH_TESTS = 'app/Services/Marketing/MarketingConsentGate.php';

    /** A generator that declares no class and that a test holds the path of. */
    private const A_SCRIPT_WITH_A_TEST = 'docs/gcc/tools/build_migration_register.php';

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

    public function test_a_change_with_no_php_file_outside_tests_says_so_rather_than_printing_an_empty_answer(): void
    {
        $answer = $this->net('docs/gcc/STATUS.md', 'tests/Unit/Ci/TheLocalTestNetFindsWhatNamesAChangeTest.php');

        $this->assertSame(0, $answer['status'], $answer['output']);
        $this->assertStringContainsString(
            'No changed PHP files outside tests/',
            $answer['output'],
            "a documentation-only change has nothing to look up and the net has to say that:\n" . $answer['output'],
        );
    }
}
