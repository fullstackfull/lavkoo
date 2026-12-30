<?php

namespace Tests\Feature\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/**
 * `database/installation-tables` makes the tables some installations of this family were born with and others were not. A shop that has them
 * runs the files over tables full of its own rows, and a shop that has not is built by them, so both are tried here.
 */
class WhatAnInstallationIsBornWithIsMadeWhereItIsMissingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        (new WholeShop())->build();
    }

    public function test_a_shop_that_has_them_keeps_every_row_of_them(): void
    {
        foreach ($this->tablesMadeByTheFiles() as $table) {
            Schema::withoutForeignKeyConstraints(fn () => DB::table($table)->insert($this->aRowOf($table)));
        }
        $before = $this->everything();
        $this->assertGreaterThan(300, count($before));

        $this->runTheFiles();

        $changed = [];
        foreach ($before as $table => $rows) {
            $lost = array_diff($rows, $this->rowsOf($table, array_keys((array) json_decode($rows[0] ?? '{}', true))));
            if ($lost !== []) {
                $changed[$table] = $lost;
            }
        }

        $this->assertSame([], $changed);
    }

    /** A file that found its table there is written down as run all the same, and taking the release back would have dropped the books of the sellers with it. */
    public function test_taking_the_release_back_takes_none_of_them(): void
    {
        foreach ($this->tablesMadeByTheFiles() as $table) {
            Schema::withoutForeignKeyConstraints(fn () => DB::table($table)->insert($this->aRowOf($table)));
        }
        $before = $this->everything();
        $files = glob(database_path('installation-tables/*.php'));
        $this->assertGreaterThan(80, count($files));

        foreach (array_reverse($files) as $file) {
            (require $file)->down();
        }

        $this->assertSame($before, $this->everything());
    }

    public function test_a_shop_that_has_not_is_given_each_of_them(): void
    {
        $made = $this->tablesMadeByTheFiles();

        $this->assertGreaterThan(50, count($made));
        $this->assertSame([], array_values(array_filter($made, static fn (string $table): bool => !Schema::hasTable($table))));
    }

    /**
     * The tables of the files as the files make them. The world of the tests has them too, but infers their columns from the code, and a key
     * over inferred columns is too long for MySQL.
     *
     * @return list<string>
     */
    private function tablesMadeByTheFiles(): array
    {
        $made = $this->tablesTheFilesMake();
        Schema::withoutForeignKeyConstraints(static fn () => array_map(Schema::dropIfExists(...), $made));
        $this->runTheFiles();

        return $made;
    }

    /** @return array<string, int|string> something in every column that takes it; the words are JSON as well, for the columns that take nothing else */
    private function aRowOf(string $table): array
    {
        $row = [];
        foreach (Schema::getColumns($table) as ['name' => $name, 'type' => $type, 'auto_increment' => $countsByItself]) {
            if ($countsByItself) {
                continue;
            }
            $width = preg_match('/char\((\d+)\)/', $type, $found) === 1 ? (int) $found[1] : 191;
            $row[$name] = match (true) {
                preg_match("/^enum\('([^']+)'/", $type, $first) === 1 => $first[1],
                str_starts_with($type, 'datetime'), str_starts_with($type, 'timestamp') => '2026-01-02 03:04:05',
                $type === 'date' => '2026-01-02',
                preg_match('/char|text|json/', $type) === 1 => $width < 6 ? substr('kept', 0, $width) : '"kept"',
                default => 1,
            };
        }

        return $row;
    }

    private function runTheFiles(): void
    {
        foreach ($this->files() as $file) {
            /** @var Migration $migration */
            $migration = require $file;
            $migration->up();
        }
    }

    /** @return array<string, list<string>> the rows of every table, each as it reads */
    private function everything(): array
    {
        $tables = [];
        foreach (Schema::getTableListing(schema: Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
            $tables[$table] = $this->rowsOf($table, ['*']);
        }

        return $tables;
    }

    /**
     * @param list<string> $columns
     * @return list<string>
     */
    private function rowsOf(string $table, array $columns): array
    {
        return $columns === [] ? [] : DB::table($table)->get($columns)->map(static fn (object $row): string => (string) json_encode($row))->all();
    }

    /** @return list<string> */
    private function tablesTheFilesMake(): array
    {
        $made = [];
        foreach ($this->files() as $file) {
            preg_match_all("/(?:Schema::|->)create\\(\\s*'([^']+)'/", (string) file_get_contents($file), $names);
            $made = [...$made, ...$names[1]];
        }

        return array_values(array_unique($made));
    }

    /** @return list<string> in the order of their dates, as they are run */
    private function files(): array
    {
        return glob(database_path('installation-tables/*.php')) ?: [];
    }
}
