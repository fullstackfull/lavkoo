<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Yaml\Yaml;

/**
 * A test that skips itself for want of the repository's history, or of one of the two app repositories, runs in the one CI job that has
 * them, and a skip there is a failure (`axis-m`: 287, 1172, 1303 and 1387).
 *
 * Every job that runs tests clones ONE commit of ONE repository. A test that places a commit in the history, follows a citation into the
 * tree an audit was read at, or reads a file of an app finds neither there and calls `markTestSkipped()`, and the job is green. Until
 * 2026-12-22 that was every run: sixteen cases of four classes, cited by the tracker as proved by jobs in which not one of them had run.
 *
 * So the job names its files, and this names whatever should be among them: a class of `tests/` that can skip with one of the reasons
 * below. A new one that is not listed is red here on the day it is written, rather than found years later in the middle of a job's log.
 */
class EveryTestThatNeedsTheHistoryRunsWhereThereIsOneTest extends TestCase
{
    private const WORKFLOW = '.github/workflows/ci.yml';

    private const JOB = 'history-and-app-repositories';

    /** How the tests of this repository word the two skips. A new wording is a new entry here. */
    private const REASONS = '/markTestSkipped\((?:(?!\);).)*?(?:shallow|not checked out beside|no checkout of)/s';

    public function test_the_job_names_every_test_that_skips_itself_without_the_history_or_the_apps(): void
    {
        $needing = $this->classesThatSkipWithoutTheHistory();

        $this->assertGreaterThanOrEqual(4, count($needing), 'the reader found fewer classes than the four it was written for');
        $this->assertSame(
            $needing,
            $this->filesTheJobRuns(),
            'the job ' . self::JOB . ' and the tests that need the history or the apps are not the same list',
        );
    }

    public function test_the_job_has_the_history_and_both_apps_and_a_skip_fails_it(): void
    {
        $job = $this->job();
        $commands = implode("\n", array_column($job['steps'], 'run'));

        $this->assertSame(0, $job['steps'][0]['with']['fetch-depth'] ?? null, 'the clone must be whole: a shallow one skips every case');
        $this->assertStringContainsString('--fail-on-skipped', $commands, 'a skip must fail this job, or it proves nothing');

        foreach (['lavkooapp', 'lavkooappseller'] as $repository) {
            $this->assertMatchesRegularExpression('/\b' . $repository . '\b/', $commands, $repository . ' is not put beside this repository');
        }

        $this->assertStringContainsString('"../$repository"', $commands, 'the tests look for the apps BESIDE this repository');
    }

    public function test_the_reader_knows_the_two_wordings_and_not_an_engine_skip(): void
    {
        $this->assertMatchesRegularExpression(self::REASONS, '$this->markTestSkipped(\'the clone is shallow, so no commit can be placed\');');
        $this->assertMatchesRegularExpression(self::REASONS, "\$this->markTestSkipped(\n    \$repository . ' is not checked out beside this one',\n);");
        $this->assertDoesNotMatchRegularExpression(self::REASONS, '$this->markTestSkipped(\'Needs a real MySQL or MariaDB\'); // a shallow clone');
    }

    /** @return list<string> */
    private function classesThatSkipWithoutTheHistory(): array
    {
        $root = dirname(__DIR__, 3);
        $found = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/tests', RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getPathname() === __FILE__ || !str_ends_with($file->getFilename(), 'Test.php')) {
                continue;
            }

            if (preg_match(self::REASONS, (string) file_get_contents($file->getPathname())) === 1) {
                $found[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }

        sort($found);

        return $found;
    }

    /** @return list<string> */
    private function filesTheJobRuns(): array
    {
        preg_match_all('#tests/\S+Test\.php#', implode("\n", array_column($this->job()['steps'], 'run')), $named);
        sort($named[0]);

        return $named[0];
    }

    /** @return array{steps: list<array<string, mixed>>} */
    private function job(): array
    {
        $workflow = Yaml::parseFile(dirname(__DIR__, 3) . '/' . self::WORKFLOW);

        $this->assertArrayHasKey(self::JOB, $workflow['jobs'], self::WORKFLOW . ' has no job ' . self::JOB);

        return $workflow['jobs'][self::JOB];
    }
}
