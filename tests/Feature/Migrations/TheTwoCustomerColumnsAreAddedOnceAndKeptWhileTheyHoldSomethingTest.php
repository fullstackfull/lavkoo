<?php

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\BuildsCustomerAuthSchema;
use Tests\TestCase;

/**
 * The two columns added to `users`, the canonical phone number (A2-06, D5) and the shop that added the customer (A2-10), change nothing that
 * is there: no row is written and no key could refuse one. Their migrations run twice without harm, and are rolled back only while the
 * column is empty, because what it holds is written nowhere else.
 *
 * `users` came with the installation dump, so {@see EveryColumnAddedToOurOwnTablesRollsBackTest} does not walk these two.
 */
class TheTwoCustomerColumnsAreAddedOnceAndKeptWhileTheyHoldSomethingTest extends TestCase
{
    use BuildsCustomerAuthSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCustomerAuthSchema();
        DB::table('users')->insert([['f_name' => 'Layla', 'phone' => '0501234567'], ['f_name' => 'Huda', 'phone' => '+966501234567']]);
    }

    /** @return array<string, array{string, string, int|string}> the migration, its column and something the column may hold */
    public static function theTwoColumns(): array
    {
        return [
            'the canonical phone number' => ['2027_02_21_113700_add_canonical_phone_to_users_table.php', 'canonical_phone', '+966501234567'],
            'the shop that added the customer' => ['2027_02_21_113800_add_the_adding_shop_to_users_table.php', 'added_by_seller_id', 7],
        ];
    }

    private function migration(string $file): object
    {
        return require database_path('migrations/' . $file);
    }

    /** @return list<array<string, mixed>> */
    private function customers(): array
    {
        return DB::table('users')->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all();
    }

    #[DataProvider('theTwoColumns')]
    public function test_it_appends_an_empty_column_and_touches_no_customer(string $file, string $column): void
    {
        $columns = Schema::getColumnListing('users');
        $customers = $this->customers();

        $this->migration($file)->up();

        $this->assertSame([...$columns, $column], Schema::getColumnListing('users'));
        $this->assertSame(array_map(static fn (array $customer): array => $customer + [$column => null], $customers), $this->customers());
    }

    /** Two accounts that hold one number already must not stop the migration, and two customers of one shop are nothing unusual. */
    #[DataProvider('theTwoColumns')]
    public function test_the_column_is_indexed_and_two_customers_may_hold_the_same(string $file, string $column, int|string $value): void
    {
        $this->migration($file)->up();

        $indexes = array_values(array_filter(Schema::getIndexes('users'), static fn (array $index): bool => $index['columns'] === [$column]));
        $this->assertSame([false], array_column($indexes, 'unique'));

        DB::table('users')->update([$column => $value]);
        $this->assertSame([$value, $value], DB::table('users')->pluck($column)->all());
    }

    #[DataProvider('theTwoColumns')]
    public function test_it_runs_again_without_harm_and_does_nothing_where_there_are_no_customers(string $file, string $column, int|string $value): void
    {
        $this->migration($file)->up();
        DB::table('users')->where('f_name', 'Layla')->update([$column => $value]);
        $customers = $this->customers();

        $this->migration($file)->up();
        $this->assertSame($customers, $this->customers());

        Schema::drop('users');
        $this->migration($file)->up();
        $this->migration($file)->down();
        $this->assertFalse(Schema::hasTable('users'));
    }

    #[DataProvider('theTwoColumns')]
    public function test_it_rolls_back_while_the_column_is_empty_and_applies_again(string $file, string $column): void
    {
        $columns = Schema::getColumnListing('users');
        $customers = $this->customers();

        $this->migration($file)->up();
        $this->migration($file)->down();

        $this->assertSame($columns, Schema::getColumnListing('users'));
        $this->assertSame($customers, $this->customers());

        $this->migration($file)->down();
        $this->migration($file)->up();
        $this->assertTrue(Schema::hasColumn('users', $column));
    }

    #[DataProvider('theTwoColumns')]
    public function test_it_refuses_to_roll_back_while_one_customer_holds_something_in_it(string $file, string $column, int|string $value): void
    {
        $this->migration($file)->up();
        DB::table('users')->where('f_name', 'Layla')->update([$column => $value]);
        $customers = $this->customers();

        try {
            $this->migration($file)->down();
            $this->fail('it was rolled back');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('Customer accounts', $refusal->getMessage());
        }

        $this->assertSame($customers, $this->customers(), 'and nothing was dropped');
    }

    public function test_the_number_is_compared_byte_for_byte_on_mysql_and_mariadb(): void
    {
        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Only MySQL and MariaDB have a collation to check.');
        }

        [$file, $column] = self::theTwoColumns()['the canonical phone number'];
        $this->migration($file)->up();

        $collation = array_column(Schema::getColumns('users'), 'collation', 'name')[$column];
        $this->assertSame('ascii_bin', $collation);
    }
}
