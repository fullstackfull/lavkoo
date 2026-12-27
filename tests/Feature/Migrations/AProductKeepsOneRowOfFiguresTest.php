<?php

namespace Tests\Feature\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AProductKeepsOneRowOfFiguresTest extends TestCase
{
    private const MIGRATION = 'migrations/2027_03_30_100000_keep_one_row_of_figures_per_product.php';

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('product_metrics');
        Schema::create('product_metrics', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('orders_count')->default(0);
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('product_metrics');
        parent::tearDown();
    }

    public function test_the_newest_row_of_each_product_stays_and_a_second_run_changes_nothing(): void
    {
        foreach ([[1, 5], [2, 7], [1, 6], [2, 8], [3, 1], [1, 9]] as [$product, $orders]) {
            DB::table('product_metrics')->insert(['product_id' => $product, 'orders_count' => $orders]);
        }

        $this->migration()->up();
        $kept = DB::table('product_metrics')->orderBy('product_id')->pluck('orders_count', 'product_id')->all();
        $this->assertSame([1 => 9, 2 => 8, 3 => 1], $kept);

        $this->migration()->up();
        $this->assertSame($kept, DB::table('product_metrics')->orderBy('product_id')->pluck('orders_count', 'product_id')->all());
    }

    public function test_the_hourly_figures_then_write_over_the_row_they_wrote(): void
    {
        $this->migration()->up();

        foreach ([3, 4] as $orders) {
            DB::table('product_metrics')->upsert([['product_id' => 1, 'orders_count' => $orders]], ['product_id'], ['orders_count']);
        }

        $this->assertSame([4], DB::table('product_metrics')->pluck('orders_count')->all());
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }
}
