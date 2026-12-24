<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * Adds to the world of a test the tables and the columns another world builder has and this one has not, exactly as that builder declares them.
 *
 * Two builders can not simply be called one after the other: each creates `products` or `currencies` for itself, and some drop them first. The other
 * builder is therefore run in a database of its own beside this one, and only what is missing here is carried over. No row is, and nothing that is here
 * changes. SQLite only, which is where a world is served from.
 */
trait BorrowsTablesOfAnotherWorld
{
    /** @param callable(): void $build */
    protected function borrowTheTablesOf(callable $build): void
    {
        $own = DB::getDefaultConnection();
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        config(['database.connections.beside' => ['name' => 'beside'] + config("database.connections.{$own}")]);
        DB::setDefaultConnection('beside');
        try {
            $build();
        } finally {
            DB::setDefaultConnection($own);
        }

        $here = array_column(DB::select("select name from sqlite_master where type = 'table'"), 'name');
        foreach (DB::connection('beside')->select("select type, name, tbl_name, sql from sqlite_master where sql is not null and name not like 'sqlite_%' order by type desc") as $made) {
            if (!in_array($made->tbl_name, $here, true)) {
                DB::statement($made->sql);
            } elseif ($made->type === 'table') {
                $this->borrowTheColumnsOf($made->name);
            }
        }
        DB::purge('beside');
    }

    private function borrowTheColumnsOf(string $table): void
    {
        $here = array_column(DB::select("pragma table_info({$table})"), 'name');
        foreach (DB::connection('beside')->select("pragma table_info({$table})") as $column) {
            if (in_array($column->name, $here, true) || ($column->notnull && $column->dflt_value === null)) {
                continue;
            }
            DB::statement("alter table \"{$table}\" add column \"{$column->name}\" {$column->type}"
                . ($column->notnull ? ' not null' : '') . ($column->dflt_value === null ? '' : " default {$column->dflt_value}"));
        }
    }
}
