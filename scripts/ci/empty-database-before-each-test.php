<?php

declare(strict_types=1);

namespace EmptyDatabaseBeforeEachTest;

use PDO;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;
use PHPUnit\Event\TestRunner\ExecutionFinished;
use PHPUnit\Event\TestRunner\ExecutionFinishedSubscriber;
use PHPUnit\Runner\Extension\Extension as PhpunitExtension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;
use RuntimeException;

/**
 * Gives every test of a FROZEN commit an empty database on a real server, without changing one file of that commit (axis-m:287).
 *
 * SQLite in memory is empty for every test; MySQL and MariaDB keep what the test before left. The tests of this tree are given an empty
 * database by their own base class (`8749f0ca`). The hotfix tip was cut before that: three of its test files create a table with a plain
 * `Schema::create`, pass on SQLite and meet the table of the test before on a server. That is the harness and not the release, and a run
 * that is red for it answers nothing about the release. The tip is the thing under test, so nothing of it is edited and nothing is laid
 * over it: PHPUnit's own extension point is the one place outside a checkout that runs before each of its tests.
 *
 *   cd <the checkout under test>
 *   vendor/bin/phpunit -c phpunit.mysql.xml --fail-on-phpunit-warning \
 *       --bootstrap <this file> --extension 'EmptyDatabaseBeforeEachTest\Extension'
 *
 * It reads the five DB_* variables the application reads, and EXPECT_DB_VERSION, the pattern of the server version the job declares. It
 * ends the run with status 2, before any test, unless the driver is mysql, the database's name says it is a throwaway one (the rule of
 * `Tests\Support\RefusesNonTestDatabases`) and the server is the one declared: it drops tables, and a suite that ran on another engine
 * than the job's name says is green and worthless. A suite that never leaves a table on that server did not run on it, whatever its
 * configuration says, so that is reported as a PHPUnit warning, which `--fail-on-phpunit-warning` turns into a red run.
 */
final class Extension implements PhpunitExtension
{
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        try {
            $database = new DisposableDatabase();
        } catch (RuntimeException $refusal) {
            fwrite(STDERR, 'empty-database-before-each-test: ' . $refusal->getMessage() . "\n");
            exit(2);
        }

        $facade->registerSubscribers(new EmptiesTheDatabase($database), new ReportsWhatTheSuiteLeft($database));
    }
}

final class DisposableDatabase
{
    /** A test that left a transaction open holds its tables: say so in seconds, and not when the job's own bound ends it. */
    private const SECONDS_TO_WAIT_FOR_A_TABLE = 60;

    private readonly PDO $server;

    private readonly string $version;

    /** How many times a test had left tables here for the next one to meet. */
    private int $timesTablesWereLeft = 0;

    public function __construct()
    {
        [$driver, $name, $declared] = [self::variable('DB_CONNECTION'), self::variable('DB_DATABASE'), self::variable('EXPECT_DB_VERSION')];
        if ($driver !== 'mysql') {
            throw new RuntimeException("DB_CONNECTION is '{$driver}'. This is for a run on a real MySQL or MariaDB server.");
        }
        if (preg_match('/(^|_)test(s|ing)?($|_)/i', $name) !== 1) {
            throw new RuntimeException("refusing to drop the tables of '{$name}': the name of a throwaway database says 'test'.");
        }

        $this->server = new PDO($this->address($name), self::variable('DB_USERNAME'), self::variable('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $this->version = (string) $this->server->query('SELECT VERSION()')->fetchColumn();
        if ($declared === '' || preg_match('/' . $declared . '/', $this->version) !== 1) {
            throw new RuntimeException("the server is '{$this->version}', which is not the one EXPECT_DB_VERSION declares ('{$declared}').");
        }

        $this->server->exec('SET SESSION foreign_key_checks = 0');
        $this->server->exec('SET SESSION lock_wait_timeout = ' . self::SECONDS_TO_WAIT_FOR_A_TABLE);
    }

    public function empty(): void
    {
        $tables = $this->server
            ->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'")
            ->fetchAll(PDO::FETCH_COLUMN);
        if ($tables === []) {
            return;
        }

        $this->timesTablesWereLeft++;
        $quoted = array_map(static fn (string $table): string => '`' . str_replace('`', '``', $table) . '`', $tables);
        $this->server->exec('DROP TABLE ' . implode(', ', $quoted));
    }

    public function whatTheSuiteLeft(): string
    {
        if ($this->timesTablesWereLeft === 0) {
            throw new RuntimeException("no test of this run left a table on {$this->version}, so this run did not test on it.");
        }

        return "Server {$this->version}: {$this->timesTablesWereLeft} test(s) met an empty database where the test before had left tables.";
    }

    private function address(string $name): string
    {
        $socket = self::variable('DB_SOCKET');
        $server = $socket !== '' ? "unix_socket={$socket}" : 'host=' . self::variable('DB_HOST') . ';port=' . self::variable('DB_PORT');

        return "mysql:{$server};dbname={$name};charset=utf8mb4";
    }

    private static function variable(string $name): string
    {
        return (string) getenv($name);
    }
}

/** Before `setUp`, so the application under test boots on the empty database it boots on under SQLite. */
final class EmptiesTheDatabase implements PreparationStartedSubscriber
{
    public function __construct(private readonly DisposableDatabase $database)
    {
    }

    public function notify(PreparationStarted $event): void
    {
        $this->database->empty();
    }
}

final class ReportsWhatTheSuiteLeft implements ExecutionFinishedSubscriber
{
    public function __construct(private readonly DisposableDatabase $database)
    {
    }

    public function notify(ExecutionFinished $event): void
    {
        fwrite(STDOUT, "\n" . $this->database->whatTheSuiteLeft() . "\n");
    }
}
