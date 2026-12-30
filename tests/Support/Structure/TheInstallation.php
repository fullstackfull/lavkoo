<?php

namespace Tests\Support\Structure;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\RefusesNonTestDatabases;

/**
 * The tables a shop of this family is born with, and what the migrations make of them.
 *
 * A shop keeps the dump its installer imports in its own tree and is asked for it. Where a tree has none, what the dump of most of them makes is recorded in
 * `tests/Fixtures/what-an-installation-is-born-with.json`: the names and types of its columns, no row, and which migrations it has behind it.
 */
final class TheInstallation
{
    use RefusesNonTestDatabases;

    private const DUMP = 'installation/backup/database.sql';
    private const RECORD = 'tests/Fixtures/what-an-installation-is-born-with.json';

    /** @param array<string, array<string, string>> $tables name => column => type @param list<string> $ran */
    private function __construct(private readonly array $tables, private readonly array $ran)
    {
    }

    public static function ofThisTree(): self
    {
        $dump = base_path(self::DUMP);

        return is_file($dump) ? self::inTheDump((string) file_get_contents($dump)) : self::ofTheFamily();
    }

    /** The one most shops of the family were born with, whichever tree this is. */
    public static function ofTheFamily(): self
    {
        $record = json_decode((string) file_get_contents(base_path(self::RECORD)), true, flags: JSON_THROW_ON_ERROR);

        return new self(tables: $record['tables'], ran: $record['ran']);
    }

    /**
     * The same one, which has not run these migrations and does not have these columns: the installation of an older release, or, where no column is named, a shop whose
     * list of migrations is behind its tables.
     *
     * @param list<string> $migrations
     * @param list<string> $columns each as `table.column`
     */
    public function without(array $migrations, array $columns = []): self
    {
        $tables = $this->tables;
        foreach ($columns as $column) {
            [$table, $name] = explode('.', $column);
            unset($tables[$table][$name]);
        }

        return new self(tables: $tables, ran: array_values(array_diff($this->ran, $migrations)));
    }

    /** A database without a table, for a world of another shape and for whoever comes after this one. */
    public function clearedAway(): void
    {
        $this->refuseUnlessDisposableTestDatabase();
        Schema::dropAllTables();
    }

    /** The tables without a row, and then every migration that is left to run, by the command a shop runs. */
    public function migrated(): void
    {
        $this->clearedAway();
        foreach ($this->tables as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns): void {
                foreach ($columns as $column => $type) {
                    $this->add(table: $table, column: $column, type: $type)->nullable($type !== 'id');
                }
            });
        }
        DB::table('migrations')->insert(array_map(static fn (string $migration): array => ['migration' => $migration, 'batch' => 1], $this->ran));

        if (Artisan::call('migrate', ['--force' => true]) !== 0) {
            throw new RuntimeException('The migrations did not run over the tables of the installation: ' . Artisan::output());
        }
    }

    private static function inTheDump(string $sql): self
    {
        preg_match_all('/^CREATE TABLE `(\w+)` \(\n(.*?)\n\)/ms', $sql, $made, PREG_SET_ORDER);
        $tables = [];
        foreach ($made as [, $name, $lines]) {
            preg_match_all('/^\s*`([^`]+)` (\w+(?:\([^)]*\))?)/m', $lines, $columns);
            $tables[$name] = array_combine($columns[1], $columns[2]);
        }

        preg_match_all('/^ALTER TABLE `(\w+)`\s+MODIFY `(\w+)` [^;]*AUTO_INCREMENT/m', $sql, $counting, PREG_SET_ORDER);
        foreach ($counting as [, $name, $column]) {
            $tables[$name][$column] = 'id';
        }

        preg_match('/^INSERT INTO `migrations`[^;]*;/m', $sql, $rows);
        preg_match_all("/\(\d+, '([^']+)', \d+\)/", $rows[0] ?? '', $ran);

        return new self(tables: $tables, ran: $ran[1]);
    }

    private function add(Blueprint $table, string $column, string $type): ColumnDefinition
    {
        return match (true) {
            $type === 'id' => $table->bigIncrements($column),
            preg_match('/^(?:var)?char\((\d+)\)$/', $type, $length) === 1 => $table->string($column, (int) $length[1]),
            preg_match('/^decimal\((\d+),(\d+)\)$/', $type, $width) === 1 => $table->decimal($column, (int) $width[1], (int) $width[2]),
            str_contains($type, 'int') => $table->bigInteger($column),
            str_starts_with($type, 'double'), str_starts_with($type, 'float') => $table->double($column),
            str_starts_with($type, 'enum') => $table->string($column),
            in_array($type, ['timestamp', 'datetime'], true) => $table->dateTime($column),
            in_array($type, ['date', 'time', 'json'], true) => $table->{$type}($column),
            default => $table->longText($column),
        };
    }
}
