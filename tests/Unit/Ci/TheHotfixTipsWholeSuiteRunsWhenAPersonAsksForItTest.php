<?php

namespace Tests\Unit\Ci;

use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\WorksInAThrowawayRepository;

/**
 * The hotfix passes the suite (`axis-m`:287): the job that answers it runs EVERY test of the commit the release is cut from, on both
 * engines in use, and cannot be green for another reason.
 *
 * What read as "the hotfix's CI is green" was four paths of the suite on the engines and the whole of it on SQLite alone. So what is held
 * here is each way in which a green run could say less than its name: another commit than the plan's tip, a path or a filter, a failure the
 * step swallows, an engine that is not the one named, and a suite that never touched the engine at all.
 *
 * The scripts of the steps are run as they are written, with what they start replaced, because a wrong quote in YAML is not visible in a
 * comparison of text. What this cannot say is that the suite PASSES: a pull request cannot start the job, and the row is closed by the run
 * a person asks for.
 */
class TheHotfixTipsWholeSuiteRunsWhenAPersonAsksForItTest extends TestCase
{
    use WorksInAThrowawayRepository;

    private const JOB = 'hotfix-tip-whole-suite';

    private const PLAN = 'docs/gcc/SECURITY_RELEASE_PLAN.md';

    private const EXTENSION_FILE = 'scripts/ci/empty-database-before-each-test.php';

    private const EXTENSION = 'EmptyDatabaseBeforeEachTest\Extension';

    /** Two tests that each create the same two tables, the second holding the first by a foreign key: what the tip's three files do. */
    private const SUITE_THAT_LEAVES_ITS_TABLES = <<<'SUITE'
        <?php
        final class CreatesTheSameTablesTest extends PHPUnit\Framework\TestCase
        {
            public function test_one(): void { $this->createThem(); }
            public function test_two(): void { $this->createThem(); }
            private function createThem(): void
            {
                $server = getenv('DB_SOCKET') ? 'unix_socket=' . getenv('DB_SOCKET') : 'host=' . getenv('DB_HOST') . ';port=' . getenv('DB_PORT');
                $database = new PDO("mysql:{$server};dbname=" . getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
                $database->exec('CREATE TABLE a_page (id INT PRIMARY KEY) ENGINE=InnoDB');
                $database->exec('CREATE TABLE a_page_line (page_id INT, FOREIGN KEY (page_id) REFERENCES a_page (id)) ENGINE=InnoDB');
                $this->addToAssertionCount(1);
            }
        }
        SUITE;

    private const SUITE_THAT_TOUCHES_NO_DATABASE = <<<'SUITE'
        <?php
        final class ReadsNoTableTest extends PHPUnit\Framework\TestCase
        {
            public function test_one(): void { $this->assertTrue(true); }
            public function test_two(): void { $this->assertTrue(true); }
        }
        SUITE;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startARepository();
    }

    protected function tearDown(): void
    {
        $this->removeTheRepository();
        parent::tearDown();
    }

    public function test_the_commit_it_tests_is_the_tip_the_plan_releases(): void
    {
        preg_match('/^TIP=([0-9a-f]{40})\b/m', $this->read(self::PLAN), $tip);
        $this->assertCount(2, $tip, "the plan's recipe no longer sets TIP to the commit it releases");
        $this->assertSame($tip[1], $this->job()['env']['HOTFIX_TIP'], 'the job tests another commit than the one the plan releases');

        $checkout = $this->step('The hotfix tip in a checkout of its own, with its history');
        $this->assertSame(['ref' => '${{ env.HOTFIX_TIP }}', 'path' => 'hotfix', 'fetch-depth' => 0], $checkout['with']);
    }

    public function test_it_waits_to_be_asked_for_and_the_merge_gate_reads_its_answer(): void
    {
        $workflow = $this->workflow();

        $this->assertSame('inputs.run_hotfix_suite', $this->job()['if'], 'a frozen commit gives every pull request the same answer, an hour later');
        $input = $workflow['on']['workflow_dispatch']['inputs']['run_hotfix_suite'];
        $this->assertSame(['boolean', false], [$input['type'], $input['default']]);
        $this->assertContains(self::JOB, $workflow['jobs']['every-gate-passed']['needs'], 'a run that asked for it and was red would read as passed');
    }

    public function test_both_engines_in_use_answer_and_each_is_the_one_its_name_says(): void
    {
        $job = $this->job();
        $cells = array_column($job['strategy']['matrix']['include'], null, 'engine');

        $this->assertSame($job['strategy']['matrix']['engine'], array_keys($cells));
        $this->assertSame(['mysql:8.0', 'mariadb:11.4.2'], array_column($cells, 'image'));
        $this->assertFalse($job['strategy']['fail-fast'], 'a failure on one engine would cancel the answer of the other');
        foreach (['8.0.46' => 'MySQL 8', '11.4.2-MariaDB-ubu2404' => 'MariaDB 11.4.2'] as $answer => $engine) {
            foreach ($cells as $name => $cell) {
                $takes = preg_match('/' . $cell['version'] . '/', $answer) === 1;
                $this->assertSame($name === $engine, $takes, "{$name} and a server that says {$answer}");
            }
        }
        $this->assertSame('${{ matrix.version }}', $job['env']['EXPECT_DB_VERSION']);
    }

    public function test_phpunit_is_given_the_whole_suite_and_the_extension_and_nothing_that_narrows_it(): void
    {
        $run = $this->runTheSuiteStep(phpunit: 'printf "%s\n" "$@"');

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame([
            '-c', 'phpunit.mysql.xml', '--display-skipped', '--fail-on-phpunit-warning',
            '--bootstrap', '../' . self::EXTENSION_FILE, '--extension', self::EXTENSION,
        ], explode("\n", trim($run->getOutput())), 'a path, a filter or a group in this list is a part of the suite under the name of the whole');
        $this->assertSame('hotfix', $this->step('Every test of the tip, each on an empty database')['working-directory']);

        require_once $this->root() . '/' . self::EXTENSION_FILE;
        $this->assertTrue(class_exists(self::EXTENSION, autoload: false));
    }

    public function test_the_step_is_red_with_the_suite_and_says_so_when_time_ended_it(): void
    {
        $failed = $this->runTheSuiteStep(phpunit: 'exit 1');
        $this->assertSame(1, $failed->getExitCode());
        $this->assertStringNotContainsString('TIMEOUT', $failed->getOutput());

        $ended = $this->runTheSuiteStep(phpunit: 'exit 124');
        $this->assertSame(124, $ended->getExitCode());
        $this->assertStringContainsString('::error::TIMEOUT', $ended->getOutput());
    }

    /** @return array<string, array{0: string, 1: int}> where the release branch ends, and how the step ends */
    public static function whereTheReleaseBranchEnds(): array
    {
        return ['at the tip' => ['tip', 0], 'at a later commit' => ['later', 1], 'nowhere: the branch was deleted' => ['', 0]];
    }

    #[DataProvider('whereTheReleaseBranchEnds')]
    public function test_a_release_branch_that_moved_on_is_not_answered_for_by_the_old_tip(string $endsAt, int $exit): void
    {
        $tip = $this->commit(['a.txt' => "1\n"], 'the tip');
        $commits = ['tip' => $tip, 'later' => $this->commit(['a.txt' => "2\n"], 'one more')];
        if ($endsAt !== '') {
            $this->git('update-ref', 'refs/remotes/origin/gcc/release/security-hotfix', $commits[$endsAt]);
        }

        $script = $this->step('The release branch still ends at this commit')['run'];
        $run = $this->runInTheRepository(['bash', '-e', '-c', $script], ['HOTFIX_TIP' => $tip]);
        $run->run();

        $this->assertSame($exit, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame($exit === 1, str_contains($run->getOutput(), '::error::'));
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> the driver, the database and what the refusal says */
    public static function databasesItMustNotTouch(): array
    {
        return [
            'another driver than the server under test' => ['sqlite', 'pharmacy_testing', "DB_CONNECTION is 'sqlite'"],
            'no driver at all' => ['', 'pharmacy_testing', "DB_CONNECTION is ''"],
            'a database that is not a throwaway one' => ['mysql', 'pharmacy', "refusing to drop the tables of 'pharmacy'"],
            'a name that only ends in those letters' => ['mysql', 'shop_latest', "refusing to drop the tables of 'shop_latest'"],
        ];
    }

    #[DataProvider('databasesItMustNotTouch')]
    public function test_the_extension_ends_the_run_before_a_test_when_the_database_is_not_a_throwaway_one(
        string $driver,
        string $database,
        string $because,
    ): void {
        $run = $this->runASuite(
            suite: self::SUITE_THAT_TOUCHES_NO_DATABASE,
            environment: ['DB_CONNECTION' => $driver, 'DB_DATABASE' => $database],
        );

        $this->assertSame(2, $run->getExitCode(), $run->getOutput());
        $this->assertStringContainsString($because, $run->getErrorOutput());
        $this->assertStringNotContainsString('OK (', $run->getOutput());
    }

    public function test_every_test_meets_an_empty_database_on_a_real_server(): void
    {
        $version = $this->versionOfTheServer();

        $without = $this->runASuite(suite: self::SUITE_THAT_LEAVES_ITS_TABLES, environment: [], extended: false);
        $this->assertSame(2, $without->getExitCode(), 'the two tests do not meet each other, so this proves nothing: ' . $without->getOutput());
        $this->assertStringContainsString('already exists', $without->getOutput());

        $with = $this->runASuite(suite: self::SUITE_THAT_LEAVES_ITS_TABLES, environment: ['EXPECT_DB_VERSION' => '^' . preg_quote($version, '/')]);
        $this->assertSame(0, $with->getExitCode(), $with->getOutput() . $with->getErrorOutput());
        $this->assertStringContainsString('OK (2 tests, 2 assertions)', $with->getOutput());
        $this->assertStringContainsString("Server {$version}:", $with->getOutput(), 'the run does not say which server answered');
    }

    public function test_a_suite_that_never_reached_the_server_is_not_green(): void
    {
        $version = $this->versionOfTheServer();

        $run = $this->runASuite(suite: self::SUITE_THAT_TOUCHES_NO_DATABASE, environment: ['EXPECT_DB_VERSION' => '^' . preg_quote($version, '/')]);

        $this->assertSame(1, $run->getExitCode(), $run->getOutput());
        $this->assertStringContainsString('so this run did not test on it', $run->getOutput());
    }

    public function test_a_server_that_is_not_the_declared_one_ends_the_run(): void
    {
        $version = $this->versionOfTheServer();

        foreach (['', '^5\.7\.'] as $declared) {
            $run = $this->runASuite(suite: self::SUITE_THAT_LEAVES_ITS_TABLES, environment: ['EXPECT_DB_VERSION' => $declared]);

            $this->assertSame(2, $run->getExitCode(), $run->getOutput());
            $this->assertStringContainsString("the server is '{$version}', which is not the one", $run->getErrorOutput());
        }
    }

    /** The empty database the last three cases need, and the version of the server it is on. */
    private function versionOfTheServer(): string
    {
        if (($_SERVER['DB_CONNECTION'] ?? 'sqlite') !== 'mysql') {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory keeps no table from one test to the next.');
        }

        $address = getenv('DB_SOCKET') ? 'unix_socket=' . getenv('DB_SOCKET') : 'host=' . getenv('DB_HOST') . ';port=' . getenv('DB_PORT');
        $server = new PDO("mysql:{$address};dbname=" . getenv('DB_DATABASE'), (string) getenv('DB_USERNAME'), (string) getenv('DB_PASSWORD'));
        $server->exec('DROP TABLE IF EXISTS a_page_line, a_page');

        return (string) $server->query('SELECT VERSION()')->fetchColumn();
    }

    /**
     * PHPUnit itself, on a suite of one file, started the way the job starts it.
     *
     * @param array<string, string> $environment
     */
    private function runASuite(string $suite, array $environment, bool $extended = true): Process
    {
        preg_match('/final class (\w+)/', $suite, $class);
        file_put_contents("{$this->repository}/{$class[1]}.php", $suite);
        $phpunit = ['php', $this->root() . '/vendor/bin/phpunit', '--no-configuration', '--do-not-cache-result'];
        $extension = ['--fail-on-phpunit-warning', '--bootstrap', $this->root() . '/' . self::EXTENSION_FILE, '--extension', self::EXTENSION];

        $run = $this->runInTheRepository([...$phpunit, ...($extended ? $extension : []), "{$class[1]}.php"], $environment);
        $run->run();

        return $run;
    }

    /** The step that runs the suite, as the workflow writes it, with PHPUnit replaced by one line of shell. */
    private function runTheSuiteStep(string $phpunit): Process
    {
        $binary = $this->repository . '/vendor/bin/phpunit';
        is_dir(dirname($binary)) || mkdir(dirname($binary), 0755, true);
        file_put_contents($binary, "#!/bin/bash\n{$phpunit}\n");
        chmod($binary, 0755);

        $run = $this->runInTheRepository(['bash', '-e', '-c', $this->step('Every test of the tip, each on an empty database')['run']]);
        $run->run();

        return $run;
    }

    /** @return array<string, mixed> */
    private function step(string $name): array
    {
        return array_column($this->job()['steps'], null, 'name')[$name];
    }

    /** @return array<string, mixed> */
    private function job(): array
    {
        return $this->workflow()['jobs'][self::JOB];
    }

    /** @return array<string, mixed> */
    private function workflow(): array
    {
        return Yaml::parse($this->read('.github/workflows/ci.yml'));
    }

    private function read(string $path): string
    {
        return (string) file_get_contents($this->root() . '/' . $path);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
