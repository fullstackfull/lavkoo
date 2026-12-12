<?php

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\Schema;
use Tests\Support\EmptiesTheWholeDatabase;
use Tests\TestCase;

/**
 * Every table this programme adds applies and rolls back, on the engine the run is pointed at (axis-M: "every GCC migration runs on
 * SQLite 8.2/8.3, MySQL 8 and MariaDB 11.4.2", and "new tables are additive and their migrations apply and roll back on MySQL and
 * MariaDB").
 *
 * Both criteria rested on a note naming three classes and some per-PR CI groups from weeks ago. What they did not have is a WALK: nothing
 * applied the programme's migrations as a set, and nothing rolled a single one of them back. That is the half that matters for a release,
 * because a migration is run once on a real database and the only thing standing between a mistake and an outage is whether `down()` does
 * what it says.
 *
 * **The set is derived, not listed.** Every migration of 2026 and 2027 whose name says it CREATES something, in filename order, which is
 * also dependency order: a table a later migration refers to was made by an earlier one. A migration added next week is in the set the day
 * it lands. Migrations that ALTER an existing table were deliberately out of scope here -- they need the installation's own schema, which is
 * not in this repository -- and the part of that scope which does NOT need it is now walked beside this file, in
 * {@see EveryColumnAddedToOurOwnTablesRollsBackTest}: the 29 of them that alter a table this programme itself creates.
 *
 * **THIS CLASS EMPTIES THE DATABASE THE RUN IS POINTED AT, and for most of its life nothing stopped it from emptying a real one.** It
 * carried a private `refuseToEmptyAnythingButATestDatabase()`, documented in its own words as "the most dangerous thing in this file and is
 * why it is guarded" -- and that method was called by NOTHING, in this file or anywhere else in the suite. `phpunit.xml` pins an in-memory
 * SQLite database, so a local run was never in danger; `phpunit.mysql.xml` leaves `DB_DATABASE` to the environment, which is the run where
 * it mattered. The dead copy is gone and the drop now goes through {@see EmptiesTheWholeDatabase}, whose only dropping method runs the
 * guard first, so no class can hold a guard it forgets to call. Exactly one file in this suite drops the tables it finds rather than tables
 * it made itself, and `RefusesNonTestDatabasesTest` now asserts that every such file goes through that trait.
 *
 * **What is asserted, in the order a release does it:** every one applies; what each one MADE is recorded (the tables that appeared, read
 * off the schema rather than off the file, so a migration that quietly stops creating something is caught); every one rolls back, in
 * REVERSE order, and the tables it made are gone; and then the whole set applies again, because a rollback nobody can re-apply is a
 * rollback that strands the database between two releases.
 *
 * **TWO of them keep a table on purpose, and each is declared with its reason.** They are not failures and they are not oversights:
 *
 *  - `audit_logs` -- the audit migration CREATES the table only if it is absent and otherwise adds two columns to the installation's own
 *    table, so its `down()` drops the columns and never the table. It also REFUSES to roll back at all once any line names a market or a
 *    company: "an audit line is not a thing to edit". A rollback that silently emptied the trail would be worse than one that stops.
 *  - `integration_settings` -- read its own comment: the Chatwoot integration has read and written this table through its model since
 *    before any migration existed, because it came with the installation dump. The migration creates it only if absent, and dropping it on
 *    the way back would delete rows no migration put there.
 *
 * Those two are the whole of the exception list, and the list is asserted to be exactly that: a third table that starts surviving a
 * rollback is a red case here, with its name, rather than a surprise on a release night.
 */
class EveryNewTableAppliesAndRollsBackTest extends TestCase
{
    use EmptiesTheWholeDatabase;

    /**
     * The tables a rollback deliberately leaves behind, and why.
     *
     * @var array<string, string>
     */
    private const KEPT_ON_PURPOSE = [
        'audit_logs' => 'an audit line is not a thing to edit: the migration adds columns to the installation\'s own table and its down() '
            . 'drops those columns, refusing outright once any line names a market or a company',
        'integration_settings' => 'it came with the installation dump and the Chatwoot integration has always read it through its model; '
            . 'the migration creates it only if absent, so dropping it would delete rows no migration put there',
    ];

    /** A floor, so a glob that matches nothing cannot pass as "every migration applied". */
    private const AT_LEAST = 55;

    /** @var list<string> every create-migration of this programme, in filename order, which is also dependency order */
    private array $migrations = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrations = collect(glob(database_path('migrations/*.php')))
            ->filter(static fn (string $path): bool => preg_match('/\/202[67]_/', $path) === 1 && str_contains($path, 'create_'))
            ->sort()
            ->values()
            ->all();

        $this->emptyEveryTable();
    }

    protected function tearDown(): void
    {
        $this->emptyEveryTable();

        parent::tearDown();
    }

    /**
     * Applies every migration in order and answers what each one made.
     *
     * @return array<string, list<string>> the migration's basename => the tables that appeared when it ran
     */
    private function applyThemAll(): array
    {
        $made = [];

        foreach ($this->migrations as $path) {
            $before = $this->tablesOfThisDatabase();

            (require $path)->up();

            $made[basename($path)] = array_values(array_diff($this->tablesOfThisDatabase(), $before));
        }

        return $made;
    }

    public function test_the_set_is_the_programmes_own_and_is_not_empty(): void
    {
        $this->assertGreaterThanOrEqual(
            self::AT_LEAST,
            count($this->migrations),
            'the walk found almost no migration, so it is walking the wrong directory and every case below proves nothing',
        );
    }

    public function test_every_one_of_them_applies_and_makes_at_least_one_table(): void
    {
        $made = $this->applyThemAll();

        $this->assertCount(count($this->migrations), $made);

        $madeNothing = array_keys(array_filter($made, static fn (array $tables): bool => $tables === []));
        $this->assertSame(
            [],
            $madeNothing,
            'a migration whose name says it creates something made no table: either it is guarded on a table this walk has not made, or it '
            . 'has quietly stopped creating what it is named for',
        );
    }

    /**
     * And every one of them rolls back, in reverse order, leaving nothing behind but the two tables that are kept on purpose.
     *
     * Reverse order because that is the order a release rolls back in: a migration that refers to an earlier one's table has to go first.
     */
    public function test_every_one_of_them_rolls_back_and_leaves_only_what_is_kept_on_purpose(): void
    {
        $made = $this->applyThemAll();

        foreach (array_reverse($made, preserve_keys: true) as $basename => $tables) {
            $path = database_path('migrations/' . $basename);

            (require $path)->down();

            $left = array_values(array_intersect($tables, $this->tablesOfThisDatabase()));
            $expected = array_values(array_intersect($tables, array_keys(self::KEPT_ON_PURPOSE)));

            $this->assertSame(
                $expected,
                $left,
                $basename . ' left ' . (implode(', ', array_diff($left, $expected)) ?: 'nothing') . ' behind. A table that survives a '
                . 'rollback by accident is a table a release cannot re-create: either fix the migration\'s down(), or declare it in '
                . 'KEPT_ON_PURPOSE with the reason it is kept.',
            );
        }

        $this->assertSame(
            array_keys(self::KEPT_ON_PURPOSE),
            $this->tablesOfThisDatabase(),
            'the only tables standing after the whole set is rolled back are the ones kept on purpose',
        );
    }

    /**
     * A rollback nobody can re-apply strands the database between two releases, so the set is applied a second time over what the rollback
     * left -- including the two tables that stayed.
     */
    public function test_the_whole_set_applies_again_over_what_the_rollback_left(): void
    {
        $firstTime = $this->applyThemAll();

        foreach (array_reverse(array_keys($firstTime)) as $basename) {
            (require database_path('migrations/' . $basename))->down();
        }

        $secondTime = $this->applyThemAll();

        $this->assertSame(
            array_keys($firstTime),
            array_keys($secondTime),
            'the set did not apply a second time, so a release that rolled back could not go forward again',
        );
        foreach ($firstTime as $basename => $tables) {
            foreach ($tables as $table) {
                $this->assertTrue(Schema::hasTable($table), $basename . ' did not make ' . $table . ' the second time round');
            }
        }
    }

    /** The exception list is a list of reasons, so nobody can quiet a failure by adding a name to it. */
    public function test_each_table_kept_on_purpose_carries_a_reason(): void
    {
        foreach (self::KEPT_ON_PURPOSE as $table => $reason) {
            $this->assertGreaterThan(60, strlen($reason), $table . ' is kept without a reason that says why');
        }
    }
}
