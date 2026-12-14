<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fails a test that read a column no table in its world has, which SQLite answers with the column's own NAME instead of
 * refusing. `SilentColumnReads` explains the mechanism and what the check does and does not look for.
 *
 * `Tests\TestCase::setUp()` calls `refuseASilentColumnRead()` for EVERY test, behind
 * `gcc.tests.silent_column_reads_are_failures`, which ships ON -- this is the gate itself, not a switch that decides who is
 * blamed for something that happens either way. With it off nothing is wired at all: no listener, no teardown callback, no
 * schema read. The verdict is given in `beforeApplicationDestroyed`, so it reads everything the test ran.
 *
 * Three things narrow it, each for a measured reason rather than out of caution:
 *
 * - **SQLite only.** A connection's own query grammar wraps `sellers.stock_limit` as `"sellers"."stock_limit"` on SQLite
 *   and as `` `sellers`.`stock_limit` `` on MySQL and MariaDB, and the detector reads DOUBLE-QUOTED identifiers -- which is
 *   the same fact that makes the mistake silent on SQLite and loud everywhere else. On the other engines there is nothing
 *   for it to read and nothing for it to do: the engine refuses the statement itself with `Unknown column`.
 * - **A test that has ALREADY failed is left alone.** Laravel rethrows a teardown callback's exception after `tearDown`,
 *   which would replace the failure the test was written to report with this one, and a secondary diagnosis that hides the
 *   primary one is worse than no diagnosis.
 * - **A test may read a missing column ON PURPOSE**, and says so with `readsAMissingColumnOnPurpose('why')`. One test in
 *   the tree does: `ASilentColumnReadIsRefusedLocallyTest::test_the_engine_either_answers_the_name_or_refuses_the_read`,
 *   which exists to show the engine answering the name. The users of that hatch are a census in that same file, asserted
 *   with `assertSame`, so a new one is declared in the commit that needs it instead of appearing quietly.
 */
trait RefusesASilentColumnRead
{
    /**
     * The statements this test ran, keyed by the statement itself.
     *
     * A page that lists twenty products runs the same `select ... from "products" where "id" = ?` twenty times, and the
     * verdict reads text: twenty copies cost twenty passes of the tokeniser and say nothing the first does not.
     *
     * @var array<string, true>
     */
    private array $statementsThisTestRan = [];

    private bool $theVerdictIsAlreadyWired = false;

    /** Why this test reads a column no table in its world declares, when it does so on purpose. */
    private ?string $aMissingColumnIsReadOnPurpose = null;

    /**
     * Declare that this test reads a missing column deliberately, and why.
     *
     * The verdict is then not given for it. Call it in the test itself, not in a fixture: a whole fixture's worth of tests
     * excused at once is how a gate stops being one.
     */
    protected function readsAMissingColumnOnPurpose(string $because): void
    {
        $this->aMissingColumnIsReadOnPurpose = $because;
    }

    private function refuseASilentColumnRead(): void
    {
        if ($this->theVerdictIsAlreadyWired || !(bool) config('gcc.tests.silent_column_reads_are_failures')) {
            return;
        }

        $this->theVerdictIsAlreadyWired = true;

        DB::listen(function ($query): void {
            $this->statementsThisTestRan[(string) $query->sql] = true;
        });

        $this->beforeApplicationDestroyed(function (): void {
            $this->failOnASilentColumnRead();
        });
    }

    private function failOnASilentColumnRead(): void
    {
        $statements = array_keys($this->statementsThisTestRan);
        if ($statements === [] || !$this->status()->isSuccess()) {
            return;
        }

        if ($this->aMissingColumnIsReadOnPurpose !== null || DB::connection()->getDriverName() !== 'sqlite') {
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

        // The schema reads below are real queries, so every `DB::listen` the test armed fires on them -- and a test may
        // arm one that THROWS, to prove its own code answers a connection that went away. Three cases of
        // LegacyCommissionSlotTest do exactly that, and on the first whole-suite run with this gate on they were its
        // three ERRORS: the throw came out of the detector's own bookkeeping, inside beforeApplicationDestroyed, and
        // turned a passing test into an error. These queries are not the code under test, so no listener of the test's
        // has any business seeing them.
        $connection = DB::connection();
        $listeners = $connection->getEventDispatcher();
        $connection->unsetEventDispatcher();

        try {
            foreach (Schema::getTables() as $table) {
                $name = (string) (is_array($table) ? ($table['name'] ?? '') : $table);
                if ($name === '') {
                    continue;
                }
                $names[] = $name;
                $names = array_merge($names, Schema::getColumnListing($name));
            }
        } finally {
            if ($listeners !== null) {
                $connection->setEventDispatcher($listeners);
            }
        }

        return array_values(array_unique($names));
    }
}
