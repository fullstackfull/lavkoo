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

    public function test_a_shop_that_has_not_is_given_each_of_them(): void
    {
        $made = $this->tablesTheFilesMake();
        $this->assertGreaterThan(50, count($made));

        Schema::withoutForeignKeyConstraints(static fn () => array_map(Schema::dropIfExists(...), $made));
        $this->runTheFiles();

        $this->assertSame([], array_values(array_filter($made, static fn (string $table): bool => !Schema::hasTable($table))));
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
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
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
            preg_match_all("/Schema::create\\(\\s*'([^']+)'/", (string) file_get_contents($file), $names);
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
