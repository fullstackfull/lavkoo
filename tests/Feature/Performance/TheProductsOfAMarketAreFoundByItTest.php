<?php

namespace Tests\Feature\Performance;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** A list of the shop asks for one market's products: the database finds them by the market instead of reading the products of every market. */
class TheProductsOfAMarketAreFoundByItTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('products');
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->char('storefront_country', 2)->default('SA');
            $table->integer('status')->default(1);
            $table->boolean('request_status')->default(0);
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('products');

        parent::tearDown();
    }

    public function test_the_products_are_found_by_their_market_and_a_second_run_adds_nothing(): void
    {
        $this->migration()->up();
        $this->migration()->up();

        $this->assertCount(1, array_filter(Schema::getIndexes('products'), static fn (array $index): bool => $index['columns'][0] === 'storefront_country'));
        $plan = DB::select((DB::getDriverName() === 'sqlite' ? 'explain query plan ' : 'explain ') . "select * from products where storefront_country = 'KW' and status = 1")[0];
        $this->assertStringContainsString('products_of_a_market_index', $plan->detail ?? $plan->possible_keys);

        $this->migration()->down();
        $this->assertFalse(Schema::hasIndex('products', 'products_of_a_market_index'));
    }

    public function test_the_index_that_keeps_a_code_unique_does_not_stand_in_for_it(): void
    {
        Schema::table('products', static function (Blueprint $table): void {
            $table->string('code', 50)->nullable();
            $table->unique(['storefront_country', 'code'], 'one_code_in_a_market');
        });

        $this->migration()->up();

        $this->assertTrue(Schema::hasIndex('products', 'products_of_a_market_index'));
    }

    public function test_an_installation_whose_products_name_no_market_is_passed_over(): void
    {
        Schema::table('products', static fn (Blueprint $table) => $table->dropColumn('storefront_country'));

        $this->migration()->up();
        $this->migration()->down();

        $this->assertFalse(Schema::hasIndex('products', 'products_of_a_market_index'));
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2027_03_28_100000_find_the_products_of_a_market.php');
    }
}
