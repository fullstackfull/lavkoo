<?php

namespace Tests\Unit\Architecture;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\ColumnTypeFidelity;
use Tests\Support\ProviderFulfillmentsTable;
use Tests\TestCase;

/**
 * One fixture declares `provider_fulfillments`, and its nullability is checked by RUNNING it rather than by reading it.
 *
 * Two security test files declared this table, in the same wrong shape: `reference` and `provider` nullable, where
 * production's `database/migrations/2026_11_05_100000_create_provider_fulfillment_tables.php` declares neither nullable.
 * The second was written on 2026-12-13 by copying the first, and `FixturesKeepProductionsNullabilityTest` reported the
 * copy as two columns that "allow NULL where production does not" -- a fixture that can write a row the live database
 * would refuse.
 *
 * **Why this file exists and a census row does not.** Moving the declaration into `Tests\Support` first put it where no
 * fidelity guard could see it. MEASURED at the time: `ColumnTypeFidelity::declarationsUnder('tests/Support')` attributed
 * ZERO declarations to `provider_fulfillments`, for two reasons at once -- the scanner reads a table name from the
 * `Schema::create` call that ENCLOSES a declaration, and an owner declares its columns in a method that create CALLS;
 * and `declare` is a reserved word, so the method had no name the scanner could read either. Both were closed the same
 * day, and `test_the_fidelity_guards_read_this_owners_declaration` holds the shape they now read. The check in this
 * file stays all the same, because it is a different check: the guards read TEXT, and this one BUILDS the table and
 * asks the engine, which is the only way a row production would refuse is shown to be refused.
 */
class OneFixtureDeclaresProviderFulfillmentsTest extends TestCase
{
    /** The files that may declare the table themselves: the one owner, and nothing else. */
    private const MAY_DECLARE_IT = [
        'tests/Support/ProviderFulfillmentsTable.php' => 'the one owner',
    ];

    /** Production refuses to leave these empty, so a fixture that allows NULL writes a row production would not take. */
    private const PRODUCTION_REFUSES_TO_LEAVE_EMPTY = ['reference', 'order_id', 'provider', 'idempotency_key'];

    public function test_no_other_test_file_declares_the_table_itself(): void
    {
        // Composed rather than written out, so this guard does not contain the call it looks for and does not have to
        // exempt itself from its own rule: the owner is the ONE file on the list, which is the statement being made.
        $theCall = "Schema::create('" . 'provider_fulfillments' . "'";
        $declaredElsewhere = [];

        foreach ($this->everyTestFile() as $path) {
            $relative = substr($path, strlen(base_path()) + 1);
            if (isset(self::MAY_DECLARE_IT[$relative])) {
                continue;
            }

            if (str_contains((string) file_get_contents($path), $theCall)) {
                $declaredElsewhere[] = $relative;
            }
        }

        sort($declaredElsewhere);

        $this->assertSame(
            [],
            $declaredElsewhere,
            "These files declare `provider_fulfillments` for themselves. Two did, in the same shape, with `reference` and\n"
            . "`provider` nullable where production declares neither nullable -- the second by copying the first. Call\n"
            . "ProviderFulfillmentsTable::createFresh(), and add the column there if the shape is short of one:\n  "
            . implode("\n  ", $declaredElsewhere),
        );
    }

    public function test_the_built_table_carries_productions_own_nullability(): void
    {
        ProviderFulfillmentsTable::createFresh();

        $production = ColumnTypeFidelity::production();
        $compared = 0;

        foreach (Schema::getColumns('provider_fulfillments') as $column) {
            $name = (string) $column['name'];
            $declared = $production['provider_fulfillments.' . $name] ?? null;
            if ($declared === null || !isset($declared['nullable'])) {
                continue;
            }

            $compared++;
            $this->assertSame(
                (bool) $declared['nullable'],
                (bool) $column['nullable'],
                sprintf(
                    'provider_fulfillments.%s is %s in this fixture and %s in %s:%d',
                    $name,
                    $column['nullable'] ? 'nullable' : 'NOT NULL',
                    $declared['nullable'] ? 'nullable' : 'NOT NULL',
                    basename((string) $declared['file']),
                    (int) $declared['line'],
                ),
            );
        }

        $this->assertGreaterThanOrEqual(
            7,
            $compared,
            'the comparison read ' . $compared . ' columns, and the fixture declares more than that: it has stopped meeting production',
        );
    }

    /**
     * The teeth of the shape above, on the engine rather than in a declaration: SQLite enforces NOT NULL, so a row
     * missing one of the four production refuses to leave empty is refused here too. With the old nullable declaration
     * every one of these inserts succeeded, which is the whole cost -- a test proving something of a row that cannot exist.
     */
    public function test_a_row_missing_what_production_requires_is_refused(): void
    {
        ProviderFulfillmentsTable::createFresh();
        $complete = ProviderFulfillmentsTable::aShipmentOf(orderId: 7001, holdReason: 'hold_route_unsupported');

        foreach (self::PRODUCTION_REFUSES_TO_LEAVE_EMPTY as $column) {
            $row = $complete;
            $row[$column] = null;

            try {
                DB::table('provider_fulfillments')->insert($row);
                $this->fail('a row with no ' . $column . ' was accepted, and production would refuse it');
            } catch (QueryException $refusal) {
                $this->assertStringContainsStringIgnoringCase($column, $refusal->getMessage());
            }
        }
    }

    public function test_the_row_the_builder_makes_is_one_the_table_takes(): void
    {
        ProviderFulfillmentsTable::createFresh();

        DB::table('provider_fulfillments')->insert([
            ProviderFulfillmentsTable::aShipmentOf(orderId: 7001, holdReason: 'hold_route_unsupported', lastError: 'ERR'),
            ProviderFulfillmentsTable::aShipmentOf(orderId: 7001, status: 'dispatched'),
        ]);

        $rows = DB::table('provider_fulfillments')->orderBy('id')->get();

        $this->assertCount(2, $rows, 'two shipments of one order, because this fixture declares no generation and no unique on it');
        $this->assertSame('hold_route_unsupported', (string) $rows[0]->hold_reason);
        $this->assertNull($rows[1]->hold_reason);
        $this->assertSame(64, strlen((string) $rows[0]->idempotency_key), 'production stores a sha256 there, and it is NOT NULL');
        $this->assertNotSame((string) $rows[0]->reference, (string) $rows[1]->reference, 'production makes the reference unique');
    }

    /**
     * The gap this file stands in for, pinned so it is a measurement and not a sentence. When the scanner learns to read
     * the table name from the `Schema::create` that CALLS a `declare(Blueprint $table)` method, this goes red: then the
     * four fidelity guards see every owner class's shape, the census rows for them have to be measured afresh, and the
     * nullability case above becomes a second opinion rather than the only check.
     */
    public function test_the_fidelity_guards_read_this_owners_declaration(): void
    {
        $nullability = [];
        foreach (ColumnTypeFidelity::declarationsUnder('tests/Support') as $declaration) {
            if (($declaration['table'] ?? null) === 'provider_fulfillments' && $declaration['column'] !== null) {
                $nullability[$declaration['column']] = $declaration['nullable'];
            }
        }

        $this->assertSame(
            [
                'reference' => false,
                'order_id' => false,
                'provider' => false,
                'idempotency_key' => false,
                'status' => false,
                'hold_reason' => true,
                'last_error_message' => true,
            ],
            $nullability,
            'the four fidelity guards read this file by text, and this is the shape they read. A column that stops being '
            . 'attributed is a scanner that stopped following `Schema::create(..., fn () => self::declare($table))`, which '
            . 'is how the whole of tests/Support was unmeasured until 2026-12-13',
        );
    }

    /** @return list<string> */
    private function everyTestFile(): array
    {
        $files = [];
        $tree = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('tests')));
        foreach ($tree as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }
}
