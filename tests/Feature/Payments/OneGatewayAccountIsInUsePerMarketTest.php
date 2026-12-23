<?php

namespace Tests\Feature\Payments;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * D2-07: the table itself keeps one account in use for a market, gateway and environment, and any number of replaced ones beside it.
 *
 * Read from the migration that makes the room: what it lets in, that it can be run again, and that it is not taken back while a replaced merchant's
 * account would be lost by it.
 */
class OneGatewayAccountIsInUsePerMarketTest extends TestCase
{
    private const TABLE = 'payment_gateway_accounts';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists(self::TABLE);
        $this->migration('2026_11_28_100000_create_payment_gateway_accounts_table')->up();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::TABLE);

        parent::tearDown();
    }

    public function test_one_account_is_in_use_and_the_replaced_ones_stay_beside_it(): void
    {
        $stored = $this->store();
        $this->room()->up();
        $this->assertSame(1, (int) DB::table(self::TABLE)->where('id', $stored)->value('in_use'), 'an account that was there is the one in use');

        $this->assertRefusesASecond();
        $this->assertRefusesASecond(['status' => 0]);

        DB::table(self::TABLE)->where('id', $stored)->update(['in_use' => null]);
        $second = $this->store();
        $this->assertRefusesASecond();
        DB::table(self::TABLE)->where('id', $second)->update(['in_use' => null]);
        $this->store();
        $this->store(['environment' => 'live']);

        $this->assertSame([2, 2], [
            DB::table(self::TABLE)->whereNull('in_use')->count(),
            DB::table(self::TABLE)->where('in_use', 1)->count(),
        ]);
    }

    public function test_it_is_run_twice_and_taken_back_to_what_was_there(): void
    {
        $this->store();
        $before = $this->shape();

        $this->room()->up();
        $after = $this->shape();
        $this->room()->up();
        $this->assertSame($after, $this->shape(), 'a second run changes nothing');
        $this->assertNotSame($before, $after);

        $this->room()->down();
        $this->assertSame($before, $this->shape());
        $this->assertRefusesASecond();
        $this->room()->down();
        $this->assertSame($before, $this->shape());
        $this->assertSame(1, DB::table(self::TABLE)->count());
    }

    /** A run that stopped half way on an engine that commits each statement is finished by the next one. */
    public function test_a_run_that_stopped_after_the_column_is_finished_by_the_next(): void
    {
        $this->room()->up();
        $finished = $this->shape();
        Schema::table(self::TABLE, static function ($table): void {
            $table->unique(['storefront_country', 'gateway', 'environment'], 'pga_market_gateway_environment');
        });

        $this->room()->up();

        $this->assertSame($finished, $this->shape());
    }

    public function test_it_is_not_taken_back_while_two_accounts_are_kept_for_one_market(): void
    {
        $this->room()->up();
        $replaced = $this->store(['in_use' => null]);
        $this->store();
        $rows = DB::table(self::TABLE)->orderBy('id')->get();

        try {
            $this->room()->down();
            $this->fail('the account of a replaced merchant has no place in the table without the column');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('two accounts for one market and gateway', $refusal->getMessage());
        }

        $this->assertEquals($rows, DB::table(self::TABLE)->orderBy('id')->get());
        DB::table(self::TABLE)->where('id', $replaced)->delete();
        $this->room()->down();
        $this->assertFalse(Schema::hasColumn(self::TABLE, 'in_use'));
    }

    private function room(): Migration
    {
        return $this->migration('2027_03_12_100000_keep_the_account_of_a_replaced_merchant');
    }

    private function migration(string $name): Migration
    {
        return require database_path("migrations/{$name}.php");
    }

    /** @param array<string, mixed> $with */
    private function store(array $with = []): int
    {
        return DB::table(self::TABLE)->insertGetId($with + [
            'storefront_country' => 'KW', 'gateway' => 'paymob_accept', 'environment' => 'test', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $with */
    private function assertRefusesASecond(array $with = []): void
    {
        try {
            $this->store($with);
        } catch (UniqueConstraintViolationException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('two accounts are in use for one market, gateway and environment');
    }

    /** @return array{list<string>, array<string, list<string>>} the columns, and the unique keys by name */
    private function shape(): array
    {
        $unique = array_filter(Schema::getIndexes(self::TABLE), static fn (array $index): bool => $index['unique'] && !$index['primary']);

        return [Schema::getColumnListing(self::TABLE), collect($unique)->sortBy('name')->pluck('columns', 'name')->all()];
    }
}
