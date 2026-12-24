<?php

namespace Tests\Feature\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * The balances of a rider in each currency are a table of their own, and the ledger names the currency of a row: nothing that is there is rewritten, a second run
 * changes nothing, and it is not rolled back over money it alone can tell apart (i:140).
 */
class ARidersMoneyInEachCurrencyMigrationTest extends TestCase
{
    private const MIGRATION = 'migrations/2027_03_11_100000_keep_a_riders_money_in_each_currency.php';

    private const BALANCES = 'deliveryman_balances';

    private const LEDGER = 'delivery_man_transactions';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dropBoth();
        Schema::create(self::LEDGER, static function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('delivery_man_id');
            $table->decimal('credit', 40, 20)->default(0);
        });
        DB::table(self::LEDGER)->insert(['delivery_man_id' => 8, 'credit' => 40]);
    }

    protected function tearDown(): void
    {
        $this->dropBoth();

        parent::tearDown();
    }

    public function test_it_adds_the_balances_and_leaves_every_row_of_the_ledger_as_it_was(): void
    {
        $this->migration()->up();

        $this->assertSame(
            ['delivery_man_id', 'currency_code', 'current_balance', 'cash_in_hand', 'pending_withdraw', 'total_withdraw'],
            array_values(array_diff(Schema::getColumnListing(self::BALANCES), ['id', 'created_at', 'updated_at'])),
        );
        $row = DB::table(self::LEDGER)->sole();
        $this->assertNull($row->currency_code, 'a row written before says nothing of its currency, which is the platform\'s own');
        $this->assertSame(40.0, (float) $row->credit);
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->migration()->up();
        $this->balance(currencyCode: 'KWD');

        $this->migration()->up();

        $this->assertSame(1, DB::table(self::BALANCES)->count());
        $this->assertCount(1, array_keys(Schema::getColumnListing(self::LEDGER), 'currency_code'));
    }

    public function test_a_ledger_that_names_its_currency_already_is_left_alone(): void
    {
        Schema::table(self::LEDGER, static fn (Blueprint $table) => $table->string('currency_code', 8)->nullable());
        DB::table(self::LEDGER)->update(['currency_code' => 'KWD']);

        $this->migration()->up();

        $this->assertSame('KWD', DB::table(self::LEDGER)->value('currency_code'));
    }

    /** Two deliveries of one market credited at once have to meet on one row. */
    public function test_a_rider_has_one_balance_of_a_currency(): void
    {
        $this->migration()->up();
        $this->balance(currencyCode: 'KWD');
        $this->balance(currencyCode: 'AED');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->balance(currencyCode: 'KWD');
    }

    public function test_it_is_rolled_back_while_it_holds_nothing_and_refused_once_it_does(): void
    {
        $this->migration()->up();
        $this->migration()->down();
        $this->assertFalse(Schema::hasTable(self::BALANCES));
        $this->assertFalse(Schema::hasColumn(self::LEDGER, 'currency_code'));

        $this->migration()->up();
        $this->balance(currencyCode: 'KWD');
        $this->assertTheRollbackIsRefused();

        DB::table(self::BALANCES)->delete();
        DB::table(self::LEDGER)->update(['currency_code' => 'KWD']);
        $this->assertTheRollbackIsRefused();
    }

    private function assertTheRollbackIsRefused(): void
    {
        try {
            $this->migration()->down();
        } catch (RuntimeException) {
            $this->assertTrue(Schema::hasTable(self::BALANCES) && Schema::hasColumn(self::LEDGER, 'currency_code'), 'and nothing was taken away');

            return;
        }

        $this->fail('money recorded in a currency of its own would be forgotten');
    }

    private function balance(string $currencyCode): void
    {
        DB::table(self::BALANCES)->insert(['delivery_man_id' => 8, 'currency_code' => $currencyCode, 'cash_in_hand' => 10.5]);
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }

    private function dropBoth(): void
    {
        Schema::dropIfExists(self::BALANCES);
        Schema::dropIfExists(self::LEDGER);
    }
}
