<?php

namespace Tests\Feature\Performance;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** A card of the catalogue asks for the reviews and the wishes of its product: the database finds them by the product instead of reading every one of them for each card. */
class TheReviewsAndTheWishesOfAProductAreFoundByItTest extends TestCase
{
    private const MIGRATION = 'migrations/2027_03_26_100000_find_the_reviews_and_the_wishes_of_a_product.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dropBoth();
        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->integer('status')->default(1);
        });
        Schema::create('wishlists', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
        });
    }

    protected function tearDown(): void
    {
        $this->dropBoth();

        parent::tearDown();
    }

    public function test_both_are_found_by_the_product_and_a_second_run_adds_nothing(): void
    {
        $this->assertStringStartsWith('SCAN', $this->wayTo('reviews'));

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame([['product_id', 'status']], $this->indexesThatBeginWithTheProduct('reviews'));
        $this->assertSame([['product_id']], $this->indexesThatBeginWithTheProduct('wishlists'));
        $this->assertStringStartsWith('SEARCH', $this->wayTo('reviews'));
        $this->assertStringStartsWith('SEARCH', $this->wayTo('wishlists'));
    }

    public function test_an_index_the_installation_made_itself_is_kept_and_no_second_one_is_added(): void
    {
        Schema::table('reviews', fn (Blueprint $table) => $table->index('product_id', 'made_by_hand'));

        $this->migration()->up();
        $this->assertSame([['product_id']], $this->indexesThatBeginWithTheProduct('reviews'));

        $this->migration()->down();
        $this->assertTrue(Schema::hasIndex('reviews', 'made_by_hand'));
        $this->assertSame([], $this->indexesThatBeginWithTheProduct('wishlists'));
    }

    public function test_an_installation_without_the_tables_is_passed_over(): void
    {
        $this->dropBoth();

        $this->migration()->up();
        $this->migration()->down();

        $this->assertFalse(Schema::hasTable('reviews'));
    }

    private function migration(): Migration
    {
        return require database_path(self::MIGRATION);
    }

    private function wayTo(string $table): string
    {
        if (DB::getDriverName() === 'sqlite') {
            return DB::select("EXPLAIN QUERY PLAN SELECT * FROM {$table} WHERE product_id = 1")[0]->detail;
        }

        return DB::select("EXPLAIN SELECT * FROM {$table} WHERE product_id = 1")[0]->possible_keys === null ? 'SCAN' : 'SEARCH';
    }

    /** @return list<list<string>> */
    private function indexesThatBeginWithTheProduct(string $table): array
    {
        return array_values(array_filter(array_column(Schema::getIndexes($table), 'columns'), static fn (array $columns): bool => $columns[0] === 'product_id'));
    }

    private function dropBoth(): void
    {
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('wishlists');
    }
}
