<?php

namespace App\Services\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Whether a table of a migration was made to its end.
 *
 * MySQL and MariaDB keep what a migration did before it stopped, and they make a table first and its keys one after another. A table that merely exists may
 * therefore lack the key that keeps a payment from being stored twice. The last key of the table is the sign that all of them were made.
 */
final class FinishedTable
{
    /** False also takes an unfinished table away, so that the migration makes it again. One that holds rows is never touched. */
    public static function stands(string $table, string $lastKey): bool
    {
        if (!Schema::hasTable($table)) {
            return false;
        }
        if (Schema::hasIndex($table, $lastKey)) {
            return true;
        }
        if (DB::table($table)->exists()) {
            throw new RuntimeException("The table {$table} was not made to its end: it has no key {$lastKey}, and it holds rows. Nothing was changed.");
        }
        Schema::drop($table);

        return false;
    }
}
