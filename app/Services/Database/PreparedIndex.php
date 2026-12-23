<?php

namespace App\Services\Database;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * An index an operator adds when they decide to, by the path of its own file and never by typing SQL (m:430).
 *
 * The files stand under `database/prepared`, which no release runs: `php artisan migrate --path=database/prepared/<file>` is the only way in,
 * so the step is recorded, can be repeated and is taken back by `migrate:rollback` with the same path. Adding an index rewrites no row. An
 * index that is there already is left alone, whatever its name, and `down()` drops only the one this file would have made.
 */
abstract class PreparedIndex extends Migration
{
    /** The table and, by the name each index is given, the columns it leads with. */
    abstract protected function table(): string;

    /** @return array<string, list<string>> */
    abstract protected function indexes(): array;

    public function up(): void
    {
        if (!Schema::hasTable($this->table())) {
            throw new RuntimeException("There is no table {$this->table()} on this server, so nothing was changed.");
        }

        foreach ($this->indexes() as $name => $columns) {
            $missing = array_diff($columns, Schema::getColumnListing($this->table()));
            if ($missing !== []) {
                throw new RuntimeException("{$this->table()} has no column " . implode(', ', $missing) . ", so {$name} was not added.");
            }
            if (!$this->isServed(name: $name, columns: $columns)) {
                Schema::table($this->table(), static fn (Blueprint $table) => $table->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->indexes()) as $name) {
            if (Schema::hasTable($this->table()) && Schema::hasIndex($this->table(), $name)) {
                Schema::table($this->table(), static fn (Blueprint $table) => $table->dropIndex($name));
            }
        }
    }

    /** @param list<string> $columns */
    private function isServed(string $name, array $columns): bool
    {
        foreach (Schema::getIndexes($this->table()) as $index) {
            if ($index['name'] === $name || array_slice($index['columns'], 0, count($columns)) === $columns) {
                return true;
            }
        }

        return false;
    }
}
