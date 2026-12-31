<?php

namespace Tests\Feature\Wholesale;

use App\Services\Wholesale\WholesaleSettings;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The tables come and go as one, a second run changes nothing, and the database itself keeps what two people at once could break. */
class TheTablesOfTheWholesalePricesTest extends TestCase
{
    private const MIGRATION = 'migrations/2027_06_01_100600_create_the_wholesale_prices.php';

    private const NAMES = ['wholesale_groups', 'wholesale_members', 'wholesale_requests', 'wholesale_prices', 'wholesale_order_lines'];

    protected function tearDown(): void
    {
        $this->tables()->down();
        parent::tearDown();
    }

    public function test_they_are_made_once_and_taken_away_whole(): void
    {
        $this->assertSame(self::NAMES, WholesaleSettings::TABLES);
        $this->tables()->up();
        DB::table('wholesale_groups')->insert(['name' => 'Pharmacies']);
        $this->tables()->up();
        $this->assertSame(1, DB::table('wholesale_groups')->count());

        $this->tables()->down();
        $this->tables()->down();
        $this->assertSame([], array_values(array_filter(self::NAMES, Schema::hasTable(...))));
    }

    public function test_a_customer_is_in_one_group_and_waits_with_one_request_and_a_price_is_there_once(): void
    {
        $this->tables()->up();
        $twice = function (string $table, array $row): void {
            DB::table($table)->insert($row);
            try {
                DB::table($table)->insert($row);
                $this->fail("$table took the same row twice");
            } catch (QueryException) {
                $this->assertSame(1, DB::table($table)->count());
            }
        };
        $twice('wholesale_members', ['user_id' => 5, 'group_id' => 1]);
        $twice('wholesale_requests', ['user_id' => 5, 'waiting_for' => 5, 'business_name' => 'Noor', 'business_number' => '1', 'status' => 'waiting']);
        $twice('wholesale_prices', ['group_id' => 1, 'product_id' => 11, 'variant' => '', 'from_quantity' => 1, 'price' => 5]);
    }

    private function tables(): object
    {
        return require database_path(self::MIGRATION);
    }
}
