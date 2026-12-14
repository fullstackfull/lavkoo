<?php

namespace Tests\Feature\Catalog;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/**
 * A query against a column the table has not got is SILENT on SQLite and an error on MySQL and MariaDB.
 *
 * This is why the catalogue fixture could omit `stock_clearance_setups.setup_by` for as long as it did. The admin clearance
 * screen asks for it before it looks a product up at all -- `ClearanceSaleController::updateDiscountAmount` calls
 * `getFirstWhere(params: ['setup_by' => 'admin'])` -- and the fixture declared seven columns, none of them that one. Locally
 * the whole Catalog directory passed. In CI, run 48970126994 on `9dd7151a`, that same single error failed three jobs: Catalog
 * on MySQL 8, Catalog on MariaDB 11.4.2 and the strict-mode channels/money/catalogue job, each reporting
 * `Unknown column 'setup_by' in 'where clause'`.
 *
 * The cause is not SQLite being lenient about unknown columns -- it is not. It is SQLite's documented compatibility rule that a
 * DOUBLE-QUOTED identifier which resolves to nothing is read as a string literal, and Laravel's SQLite grammar double-quotes
 * every identifier. So `where "setup_by" = 'admin'` compares the string 'setup_by' with the string 'admin', matches nothing and
 * raises nothing: the test sees an empty result, which is exactly what a correct refusal looks like.
 *
 * Both halves are asserted here, on whichever engine is running, so the asymmetry is a measured statement of this repository
 * rather than something a session has to rediscover from a CI log. It also means no local run can prove a fixture declares the
 * columns its code reads -- only the MySQL and MariaDB jobs can -- which is the strongest argument this programme has for
 * keeping them.
 *
 * ## Why the fix is one declaration and not two
 *
 * `BuildsStorefrontVisibilityWorld` uses this same trait and then ALTERed the table to add exactly these seven columns, because
 * its own readers needed them. Giving the base fixture the columns and leaving that `Schema::table` in place would be a
 * duplicate-column error on every engine, so the patch is gone: the table is declared once, where the trait that creates it
 * declares it. The one nullability divergence `FixturesKeepProductionsNullabilityTest` recorded for that file was this column --
 * `setup_by` nullable where production declares it NOT NULL -- so its census row went with the patch, and the totals that guard
 * quotes fell by one.
 */
class AColumnAFixtureNeverDeclaredIsSilentOnSqliteTest extends TestCase
{
    use BuildsProductCatalog;

    private const PROBE = 'a_probe_of_what_the_engine_says_about_a_missing_column';

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::PROBE);

        parent::tearDown();
    }

    public function test_a_where_on_a_column_that_is_not_there_answers_nothing_on_sqlite_and_raises_on_mysql(): void
    {
        $this->readsAMissingColumnOnPurpose('this case IS the asymmetry: it asks the engine what it says about a column that is not there');

        $this->buildProbeTable();

        $raised = null;
        $answered = 'the query was never run';

        try {
            $answered = DB::table(self::PROBE)->where(['no_such_column' => 'admin'])->first();
        } catch (QueryException $exception) {
            $raised = $exception->getMessage();
        }

        if ($this->engineIsSqlite()) {
            $this->assertNull($raised, 'SQLite raised after all, so the reason this family hides locally has changed: ' . $raised);
            $this->assertNull($answered, 'SQLite answered a row for a column that does not exist');

            return;
        }

        $this->assertNotNull($raised, 'this engine answered nothing-found for a column that is not there, which hides every missing column');
        $this->assertStringContainsString('no_such_column', $raised);
    }

    /** The quoting is the whole of it: the same comparison written without quotes raises on SQLite too. */
    public function test_the_same_comparison_unquoted_raises_on_sqlite_as_well(): void
    {
        if (!$this->engineIsSqlite()) {
            $this->markTestSkipped('the statement is about SQLite, and this run is on another engine');
        }

        $this->buildProbeTable();

        $this->expectException(QueryException::class);
        DB::select('select * from ' . self::PROBE . ' where no_such_column = ?', ['admin']);
    }

    /** What the red actually was: the catalogue's own fixture, which now declares the columns the admin screens ask for. */
    public function test_the_catalogue_fixture_declares_the_clearance_columns_the_admin_screens_read(): void
    {
        $this->buildCatalogTables();

        foreach (['setup_by', 'user_id', 'shop_id', 'discount_type', 'discount_amount'] as $column) {
            $this->assertTrue(
                Schema::hasColumn('stock_clearance_setups', $column),
                "stock_clearance_setups.{$column} is declared by the migration and read by the clearance screens, and this fixture "
                . 'does not build it -- which no SQLite run can tell you',
            );
        }
    }

    private function buildProbeTable(): void
    {
        Schema::dropIfExists(self::PROBE);
        Schema::create(self::PROBE, function (Blueprint $table): void {
            $table->id();
            $table->boolean('is_active')->default(false);
        });
    }

    private function engineIsSqlite(): bool
    {
        return DB::connection()->getDriverName() === 'sqlite';
    }
}
