<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fails a test that read a column no table in its world has, which SQLite answers with the column's own NAME instead of
 * refusing. `SilentColumnReads` explains the mechanism and what the check does and does not look for.
 *
 * Call `refuseASilentColumnRead()` from the test's set-up, after the application exists -- a fixture trait's own
 * table-building method is the natural place, so every test file that uses that fixture is covered without saying so. The
 * verdict is given in `beforeApplicationDestroyed`, so it reads everything the test ran, not only what one helper ran.
 *
 * A test that has ALREADY failed is left alone. Laravel rethrows a teardown callback's exception after `tearDown`, which
 * would replace the failure the test was written to report with this one, and a secondary diagnosis that hides the primary
 * one is worse than no diagnosis: a test failing for its own reason has not earned a second verdict.
 */
trait RefusesASilentColumnRead
{
    /** @var list<string> */
    private array $statementsThisTestRan = [];

    private function refuseASilentColumnRead(): void
    {
        DB::listen(function ($query): void {
            $this->statementsThisTestRan[] = (string) $query->sql;
        });

        $this->beforeApplicationDestroyed(function (): void {
            $this->failOnASilentColumnRead();
        });
    }

    private function failOnASilentColumnRead(): void
    {
        $statements = $this->statementsThisTestRan;
        if ($statements === [] || !$this->status()->isSuccess()) {
            return;
        }

        $unknown = SilentColumnReads::unknownIdentifiers($statements, $this->everyNameThisWorldHas($statements));
        if ($unknown === []) {
            return;
        }

        $report = '';
        foreach (array_slice($unknown, 0, 5) as $read) {
            $report .= "\n  " . $read['identifier'] . '  read by: ' . $read['statement'];
        }

        $this->fail(
            'This test read ' . count($unknown) . ' name(s) that no table in its world declares, which SQLite answers with '
            . "the name itself rather than refusing:\n" . $report
            . "\n\nOn MySQL and MariaDB each of these is `Unknown column`. Declare the column in the fixture that builds the"
            . ' table, with the migration that adds it named, or stop the code under test reading it.',
        );
    }

    /** @return list<string> */
    private function everyNameThisWorldHas(array $statements): array
    {
        $names = SilentColumnReads::namesDeclaredBy($statements);
        foreach (Schema::getTables() as $table) {
            $name = (string) (is_array($table) ? ($table['name'] ?? '') : $table);
            if ($name === '') {
                continue;
            }
            $names[] = $name;
            $names = array_merge($names, Schema::getColumnListing($name));
        }

        return array_values(array_unique($names));
    }
}
