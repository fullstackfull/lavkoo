<?php

namespace Tests\Support;

use App\Services\Migrations\ProgrammeMigrations;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The tables and columns the migrations of this programme rely on, as their own list names them, for a database that has some of them or none. */
trait BuildsWhatTheMigrationsRelyOn
{
    private function addWhatTheMigrationsRelyOn(): void
    {
        foreach ($this->whatTheMigrationsRelyOn() as $table => $columns) {
            $exists = Schema::hasTable($table);
            $missing = array_diff($columns, ['id'], $exists ? Schema::getColumnListing($table) : []);
            $define = static function (Blueprint $blueprint) use ($exists, $missing): void {
                if (!$exists) {
                    $blueprint->id();
                }
                foreach ($missing as $column) {
                    match (true) {
                        str_ends_with($column, '_at') => $blueprint->timestamp($column)->nullable(),
                        str_ends_with($column, '_id') => $blueprint->unsignedBigInteger($column)->nullable(),
                        str_ends_with($column, '_values'), $column === 'additional_data' => $blueprint->text($column)->nullable(),
                        default => $blueprint->string($column, 50)->nullable(),
                    };
                }
            };
            if (!$exists) {
                Schema::create($table, $define);
            } elseif ($missing !== []) {
                Schema::table($table, $define);
            }
        }

        Schema::create('migrations', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('migration');
            $table->integer('batch');
        });
        DB::table('migrations')->insert(['migration' => '2014_10_12_000000_create_users_table', 'batch' => 1]);
    }

    /** @return array<string, list<string>> table => columns, without what the migrations make themselves */
    private function whatTheMigrationsRelyOn(): array
    {
        $list = json_decode((string) file_get_contents(database_path(ProgrammeMigrations::LIST)), true);
        $own = array_merge(...array_column($list, 'creates'));
        $tables = [];
        $added = [];

        foreach ($list as $entry) {
            foreach ($entry['relies_on'] as $table => $columns) {
                if (in_array($table, $own, true)) {
                    continue;
                }

                $tables[$table] = array_values(array_unique([...($tables[$table] ?? []), ...array_diff($columns, $added[$table] ?? [])]));
                $added[$table] = [...($added[$table] ?? []), ...$entry['adds']];
            }
        }

        return $tables;
    }
}
