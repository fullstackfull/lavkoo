<?php

namespace Tests\Feature\Performance;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** A basket is found by its customer, its group and its product, so a checkout reads and holds the rows of one basket and of no other. */
class TheBasketOfACustomerIsFoundByItTest extends TestCase
{
    private const CARTS = [['customer_id', 'is_guest'], ['cart_group_id'], ['product_id']];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('carts');
        Schema::dropIfExists('cart_shippings');
        Schema::create('carts', static function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('customer_id')->nullable();
            $table->string('cart_group_id', 191)->nullable();
            $table->bigInteger('product_id')->nullable();
            $table->tinyInteger('is_guest')->default(0);
        });
        Schema::create('cart_shippings', static function (Blueprint $table): void {
            $table->id();
            $table->string('cart_group_id', 191)->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('carts');
        Schema::dropIfExists('cart_shippings');

        parent::tearDown();
    }

    public function test_a_basket_is_found_by_each_of_its_owners_and_a_second_run_adds_nothing(): void
    {
        $this->migration()->up();
        $this->migration()->up();

        foreach (self::CARTS as $columns) {
            $this->assertSame(1, $this->indexesOn('carts', $columns), implode(',', $columns));
        }
        $this->assertSame(1, $this->indexesOn('cart_shippings', ['cart_group_id']));

        $this->migration()->down();
        $this->assertSame([0, 0, 0, 0], [...array_map(fn (array $columns): int => $this->indexesOn('carts', $columns), self::CARTS), $this->indexesOn('cart_shippings', ['cart_group_id'])]);
    }

    public function test_an_index_the_shop_made_itself_is_neither_doubled_nor_dropped(): void
    {
        Schema::table('carts', static fn (Blueprint $table) => $table->index(['customer_id', 'is_guest', 'product_id'], 'their_own'));

        $this->migration()->up();
        $this->assertSame(1, $this->indexesOn('carts', ['customer_id', 'is_guest']));

        $this->migration()->down();
        $this->assertTrue(Schema::hasIndex('carts', 'their_own'));
    }

    public function test_an_installation_without_the_tables_is_passed_over(): void
    {
        Schema::dropIfExists('carts');
        Schema::dropIfExists('cart_shippings');

        $this->migration()->up();
        $this->migration()->down();

        $this->assertFalse(Schema::hasTable('carts'));
    }

    public function test_the_basket_of_one_customer_is_read_without_reading_the_others(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('How a table is read is asked of the engine the shops run on.');
        }

        $this->migration()->up();
        DB::table('carts')->insert(array_map(static fn (int $id): array => ['customer_id' => $id, 'cart_group_id' => "group-$id", 'product_id' => $id % 7, 'is_guest' => 0], range(1, 300)));

        $ofACustomer = (array) DB::selectOne('explain select * from carts where customer_id = 5 and is_guest = 0');
        $ofAGroup = (array) DB::selectOne("explain select * from carts where cart_group_id = 'group-5'");

        $this->assertSame(['carts_of_one_customer_index', 'carts_of_one_group_index'], [$ofACustomer['key'], $ofAGroup['key']]);
        $this->assertSame([1, 1], [(int) $ofACustomer['rows'], (int) $ofAGroup['rows']]);
    }

    /** @param list<string> $columns */
    private function indexesOn(string $table, array $columns): int
    {
        return count(array_filter(Schema::getIndexes($table), static fn (array $index): bool => array_slice($index['columns'], 0, count($columns)) === $columns));
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2027_04_01_100000_find_the_basket_of_one_customer.php');
    }
}
