<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * For the handful of tests that have to start from an EMPTY database -- the migration walks, which apply this programme's migrations as a
 * set and read what each one made off the schema itself.
 *
 * Dropping every table of the database the run is pointed at is the most dangerous thing any test in this repository does, and it is one
 * method here rather than one per class for exactly that reason: the guard cannot be forgotten, because the only method that drops anything
 * runs it first. `phpunit.xml` pins an in-memory SQLite database that is built and thrown away for each test, so there is nothing there to
 * protect; `phpunit.mysql.xml` deliberately leaves `DB_DATABASE` to the environment, so on a real engine the connection points at whatever
 * the person running the suite exported -- which may be a restored copy of the shop.
 *
 * The guard is {@see RefusesNonTestDatabases}, the stricter of this suite's two: it refuses a SQLite FILE as well, allowing only
 * `:memory:`, which is the right rule for a class that empties a whole database rather than dropping tables it made itself.
 */
trait EmptiesTheWholeDatabase
{
    use RefusesNonTestDatabases;

    /**
     * Empties the database, refusing anything but a disposable test database first.
     *
     * Foreign keys are off while it runs, because the tables go in whatever order the schema lists them and a child may outlive its parent
     * for the length of the loop.
     */
    protected function emptyEveryTable(): void
    {
        $this->refuseUnlessDisposableTestDatabase();

        Schema::disableForeignKeyConstraints();

        foreach ($this->tablesOfThisDatabase() as $table) {
            Schema::dropIfExists($table);
        }

        Schema::enableForeignKeyConstraints();
    }

    /**
     * The tables of THIS database, by name.
     *
     * Filtered by schema on an engine that has more than one, which a first version did not do and paid for twice. On MySQL and MariaDB
     * `Schema::getTables()` answers every schema the connection's user can see, so a second test database on the same server was read as
     * tables a migration walk had made: `currencies` and `orders` each appeared twice in the diff. Then the filter itself was applied on
     * SQLite, where the schema is `main` and the database is `:memory:`, and it removed every table -- so the walk reported that no
     * migration had created anything. Both are written down because the two engines disagree about what a schema is.
     *
     * @return list<string>
     */
    protected function tablesOfThisDatabase(): array
    {
        // Only where there is more than one schema to confuse. SQLite answers `main` as the schema of a database named `:memory:`, so
        // comparing the two names there filtered EVERY table out -- the first version of this filter did exactly that and reported that
        // no migration had made anything.
        $connection = DB::connection();
        $here = $connection->getDriverName() === 'sqlite' ? null : $connection->getDatabaseName();

        return collect(Schema::getTables())
            ->filter(static fn (array $table): bool => $here === null || ($table['schema'] ?? $here) === $here)
            ->pluck('name')
            ->reject(static fn (string $name): bool => str_starts_with($name, 'sqlite_'))
            ->sort()
            ->values()
            ->all();
    }
}
