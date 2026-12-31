<?php

namespace App\Services\Migrations;

use RuntimeException;

/**
 * This programme's own migrations, and what each expects of the database it is run on.
 *
 * The list is built from the migrations by `docs/gcc/tools/build_migration_reliance.php`. The platform's own older migrations are not in it:
 * they belong to the vendor and nothing here judges them.
 */
final class ProgrammeMigrations
{
    public const LIST = 'data/migrations/what-they-rely-on.json';

    /** The first day of this programme's migrations; every later file is one of them. */
    public const FIRST = '2026_11_05';

    /** @var array<string, array{creates: list<string>, adds: list<string>, relies_on: array<string, list<string>>, changes_structure: bool, may_add_nothing: string|null}>|null */
    private ?array $list = null;

    /** @return list<string> in the order a migrator runs them */
    public function names(): array
    {
        return array_keys($this->list());
    }

    /**
     * @param list<string> $ran the names in the database's own migrations table
     * @return list<string>
     */
    public function pending(array $ran): array
    {
        return array_values(array_diff($this->names(), $ran));
    }

    /** Whether running it on a database that lacked it has to leave something new behind in the structure. */
    public function hasToAddSomething(string $migration): bool
    {
        $entry = $this->list()[$migration];

        return $entry['changes_structure'] && $entry['may_add_nothing'] === null;
    }

    /**
     * What the pending migrations need and this database lacks. A migration that alters a missing table returns without doing its work, so an
     * answer here means that running them would look like a success and be none.
     *
     * @param list<string> $pending
     * @param callable(string): list<string> $columnsOf the columns of a table, and an empty list for a table that is not there
     * @return list<string>
     */
    public function missingFrom(array $pending, callable $columnsOf): array
    {
        $missing = [];
        $made = [];
        $added = [];

        foreach ($pending as $migration) {
            $entry = $this->list()[$migration];

            foreach ($entry['relies_on'] as $table => $columns) {
                if (isset($made[$table])) {
                    continue;
                }

                $present = $columnsOf($table);

                if ($present === []) {
                    $missing[$table] ??= "table {$table} (needed first by {$migration})";
                    continue;
                }

                foreach (array_diff($columns, $present, $added[$table] ?? []) as $column) {
                    $missing["{$table}.{$column}"] ??= "column {$table}.{$column} (needed first by {$migration})";
                }

                $added[$table] = [...($added[$table] ?? []), ...$entry['adds']];
            }

            $made += array_fill_keys($entry['creates'], true);
        }

        return array_values($missing);
    }

    /** @return array<string, array{creates: list<string>, adds: list<string>, relies_on: array<string, list<string>>, changes_structure: bool, may_add_nothing: string|null}> */
    private function list(): array
    {
        return $this->list ??= json_decode((string) file_get_contents(database_path(self::LIST)), true)
            ?? throw new RuntimeException(self::LIST . ' is not readable, so nothing can be said about what the migrations rely on.');
    }
}
