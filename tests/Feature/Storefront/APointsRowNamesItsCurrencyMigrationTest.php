<?php

namespace Tests\Feature\Storefront;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\BuildsLedgerWorld;
use Tests\TestCase;

/** The currency of a points row (E-05, e:119): one nullable column, empty on every row that exists, and never dropped while a row says something. */
class APointsRowNamesItsCurrencyMigrationTest extends TestCase
{
    use BuildsLedgerWorld;

    private const TABLE = 'loyalty_point_transactions';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildLedgerWorld(attributed: false);
        $this->ledgerMigration()->up();
    }

    protected function tearDown(): void
    {
        $this->dropLedgerWorld();

        parent::tearDown();
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2027_03_19_100000_let_a_points_row_name_its_currency.php');
    }

    public function test_a_row_that_exists_stays_empty_and_a_second_run_adds_nothing(): void
    {
        DB::table(self::TABLE)->insert(['transaction_id' => 'before', 'storefront_country' => 'KW']);
        $columns = Schema::getColumnListing(self::TABLE);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame([...$columns, 'currency_code'], Schema::getColumnListing(self::TABLE));
        $this->assertNull(DB::table(self::TABLE)->value('currency_code'));
    }

    public function test_an_unused_column_rolls_back_and_a_used_one_is_kept(): void
    {
        $columns = Schema::getColumnListing(self::TABLE);
        $this->migration()->up();
        $this->migration()->down();
        $this->assertSame($columns, Schema::getColumnListing(self::TABLE));

        $this->migration()->up();
        DB::table(self::TABLE)->insert(['transaction_id' => 'after', 'currency_code' => 'KWD']);

        try {
            $this->migration()->down();
            $this->fail('a currency that is recorded was forgotten');
        } catch (RuntimeException) {
            $this->assertSame('KWD', DB::table(self::TABLE)->value('currency_code'));
        }
    }

    public function test_a_ledger_that_does_not_exist_is_skipped(): void
    {
        Schema::dropIfExists(self::TABLE);

        $this->migration()->up();
        $this->migration()->down();

        $this->assertFalse(Schema::hasTable(self::TABLE));
    }
}
