<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Tests\Support\RefusesNonTestDatabases;
use Tests\TestCase;

/**
 * The seller API tests create the store's own tables and drop them first, so they must run the guard before any drop: only the in-memory
 * database of the testing environment, or a database whose name says "test", is disposable. No query is sent to the database here, so a
 * database that is not disposable is only named, never touched.
 */
class RefusesNonTestDatabasesTest extends TestCase
{
    use RefusesNonTestDatabases;

    /** @return iterable<string, array{0: string}> */
    public static function databasesThatAreNotDisposable(): iterable
    {
        foreach (['lavkoo', 'pharmacy_production', 'shop_latest', 'contest', 'testimony'] as $name) {
            yield $name => [$name];
        }
    }

    /** @return iterable<string, array{0: string}> */
    public static function databasesThatAreDisposable(): iterable
    {
        foreach (['test', 'wf_pr52_test', 'shop_tests', 'app_testing', 'test_orders'] as $name) {
            yield $name => [$name];
        }
    }

    public function test_the_in_memory_database_of_the_testing_environment_is_disposable(): void
    {
        $this->refuseUnlessDisposableTestDatabase();

        $this->assertSame('testing', $this->app->environment());
    }

    #[DataProvider('databasesThatAreNotDisposable')]
    public function test_a_database_whose_name_does_not_say_test_is_refused(string $database): void
    {
        $this->nameTheMysqlDatabase($database);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Refusing to drop tables of '{$database}'");

        $this->refuseUnlessDisposableTestDatabase();
    }

    #[DataProvider('databasesThatAreDisposable')]
    public function test_a_database_whose_name_says_test_is_disposable(string $database): void
    {
        $this->nameTheMysqlDatabase($database);

        $this->refuseUnlessDisposableTestDatabase();

        $this->assertSame($database, DB::connection()->getDatabaseName());
    }

    public function test_a_database_file_is_refused_even_in_the_testing_environment(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => '/var/www/storage/shop.sqlite']);
        DB::purge();

        $this->expectException(RuntimeException::class);

        $this->refuseUnlessDisposableTestDatabase();
    }

    public function test_the_testing_environment_is_required_even_for_a_database_that_says_test(): void
    {
        $this->nameTheMysqlDatabase('lavkoo_test');
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);

        $this->refuseUnlessDisposableTestDatabase();
    }

    /**
     * A test that drops tables it did not make itself either goes through the guarded trait, or says here why it is not emptying anything.
     *
     * Most helpers in this suite drop tables they made themselves and name every one of them, which is why 316 files call `dropIfExists`
     * and this case is about three. The dangerous shape is the other one: ask the database what tables it HAS and drop those, which on
     * `phpunit.mysql.xml` -- where `DB_DATABASE` comes from the environment -- is every table of whatever the person running the suite
     * exported. `EveryNewTableAppliesAndRollsBackTest` did exactly that with a private `refuseToEmptyAnythingButATestDatabase()` that
     * nothing ever called, documented in its own words as "the most dangerous thing in this file and is why it is guarded". That is the
     * failure this case exists to stop repeating: the drop now lives in `Tests\Support\EmptiesTheWholeDatabase`, whose only dropping
     * method runs the guard first, so a class cannot hold a guard it forgets to call.
     *
     * @var array<string, string> the files that read the listing and drop without the trait, and why each is not emptying a database
     */
    private const DROPS_ONLY_WHAT_IT_MADE = [
        'tests/Unit/Architecture/MigrationsRunTwiceTest.php' => 'it fingerprints the schema before it runs anything and drops only the '
            . 'tables that were NOT there when it started (dropWhatWasNotThere), so a table of a real database is never named -- and its '
            . 'own reader asks for one schema by name, after a run aimed a drop at a sibling database through a qualified name',
    ];

    public function test_every_test_that_empties_a_whole_database_goes_through_the_guarded_trait(): void
    {
        $unguarded = [];

        foreach ($this->testFilesThatDropWhatTheyFind() as $file) {
            $relative = str_replace(base_path() . '/', '', $file);

            if (array_key_exists($relative, self::DROPS_ONLY_WHAT_IT_MADE)) {
                continue;
            }

            if (!str_contains((string) file_get_contents($file), 'EmptiesTheWholeDatabase')) {
                $unguarded[] = $relative;
            }
        }

        $this->assertSame(
            [],
            $unguarded,
            'a test drops the tables it finds in the database rather than tables it made itself, without going through '
            . 'Tests\Support\EmptiesTheWholeDatabase: on a real engine that is every table of whatever DB_DATABASE names. Use the trait, '
            . 'or declare in DROPS_ONLY_WHAT_IT_MADE why it drops nothing it did not make.',
        );
    }

    /** The scan has to find them, or the case above would pass by finding nothing; and a declared file has to still be one of them. */
    public function test_the_scan_finds_the_five_tests_that_drop_what_they_did_not_name(): void
    {
        $found = array_map(
            static fn (string $file): string => basename($file),
            $this->testFilesThatDropWhatTheyFind(),
        );

        sort($found);

        $this->assertSame(
            [
                'EveryColumnAddedToOurOwnTablesRollsBackTest.php',
                'EveryColumnAddedToTheInstallationsTablesRollsBackTest.php',
                'EveryNewTableAppliesAndRollsBackTest.php',
                'MigrationsRunTwiceTest.php',
                'TheApprovalTablesKeepWhatTheyHoldTest.php',
            ],
            $found,
            'the three migration walks, the run-twice test and the one of the approval tables are the tests that drop tables they did not name; a sixth is either a new '
            . 'walk to add to the trait or a test that should be dropping only the tables it made',
        );

        foreach (array_keys(self::DROPS_ONLY_WHAT_IT_MADE) as $declared) {
            $this->assertContains(basename($declared), $found, $declared . ' is declared here and the scan no longer finds it');
            $this->assertGreaterThan(
                100,
                strlen(self::DROPS_ONLY_WHAT_IT_MADE[$declared]),
                $declared . ' is excused without a reason that says why it empties nothing',
            );
        }
    }

    /**
     * The test files that ask the database what tables it holds and then drop them.
     *
     * Two files are excluded by name and not by accident: the trait, which is the one guarded place where that is done, and this file,
     * which names those calls as the strings it searches for.
     *
     * @return list<string>
     */
    private function testFilesThatDropWhatTheyFind(): array
    {
        $files = [];
        $walker = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('tests')));

        foreach ($walker as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $path = $file->getPathname();

            if (str_ends_with($path, 'tests/Support/EmptiesTheWholeDatabase.php') || $path === __FILE__) {
                continue;
            }

            $source = (string) file_get_contents($path);

            if (str_contains($source, 'emptyEveryTable()')) {
                $files[] = $path;

                continue;
            }

            // A table NAME that came from a variable, beside a read of what the database holds. A helper that drops the tables it made
            // itself names them one by one or loops over its own list and asks the database nothing, which is why 316 files call
            // `dropIfExists` and this scan answers three. `StaffCountryMigrationTest` reads the listing to fingerprint columns and drops
            // one table by name, so it is correctly not here.
            $dropsANameItWasGiven = preg_match('/drop(IfExists|AllTables)\(\s*\$/', $source) === 1;
            $asksWhatIsThere = str_contains($source, 'Schema::getTables()')
                || str_contains($source, 'Schema::getTableListing(')
                || str_contains($source, 'tablesOfThisDatabase()');

            if ($dropsANameItWasGiven && $asksWhatIsThere) {
                $files[] = $path;
            }
        }

        sort($files);

        return $files;
    }

    private function nameTheMysqlDatabase(string $database): void
    {
        config(['database.default' => 'mysql', 'database.connections.mysql.database' => $database]);
        DB::purge();
    }
}
