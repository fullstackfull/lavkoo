<?php

namespace App\Console\Commands\Concerns;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * A command that takes `--connection` does ALL its work on that database, and writes to one only when the operator has named it too.
 *
 * Eloquent, the query builder and the schema builder ask for the default connection whenever nobody names one, so a connection that is
 * set for part of a run covers part of a run. A command that checked a copy over the named connection and then wrote with the default one
 * would check one database and change another, which is the one thing a rehearsal on a copy must not be able to do.
 */
trait WorksOnTheDatabaseItNames
{
    /**
     * Runs the work with the named connection as the one every unnamed query uses, and gives the process its own back afterwards.
     *
     * @param Closure(): int $work
     */
    private function onTheDatabaseItNames(Closure $work): int
    {
        $previous = DB::getDefaultConnection();
        $named = $this->option('connection') ?: $previous;

        if (!is_array(config("database.connections.{$named}"))) {
            $this->error("There is no database connection named '{$named}'.");

            return self::FAILURE;
        }

        DB::setDefaultConnection($named);

        try {
            return $work();
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    /** Why this run is not on the database the operator named, or null when it is or nobody named one: what it reads there answers another question. */
    private function refusalOfAnotherDatabase(): ?string
    {
        $expected = trim((string) $this->option('expect-database'));
        $connected = $this->databaseTheServerNames();

        return $expected === '' || $connected === $expected
            ? null
            : "This run is on the database '{$connected}' and not on '{$expected}'. Nothing was compared and nothing was written.";
    }

    /** Why this run may not write to the database it is on, or null when the operator named that very database. */
    private function refusalToWriteHere(): ?string
    {
        $expected = trim((string) $this->option('expect-database'));

        if ($expected === '') {
            return 'A run that writes has to name the database it writes to. Pass --expect-database= with its name; nothing was written.';
        }

        $connected = $this->databaseTheServerNames();

        return $connected === $expected ? null : "This run would write to the database '{$connected}' and not to '{$expected}'. Nothing was written.";
    }

    /** Asked of the server, over the connection the writes go through, because what a configuration says is what somebody meant. */
    private function databaseTheServerNames(): string
    {
        $connection = DB::connection();

        return $connection->getDriverName() === 'sqlite'
            ? $connection->getDatabaseName()
            : (string) $connection->scalar(query: 'select database()', useReadPdo: false);
    }
}
