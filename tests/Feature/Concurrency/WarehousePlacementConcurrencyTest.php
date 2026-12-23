<?php

namespace Tests\Feature\Concurrency;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\TestCase;

/**
 * Two placements of one product into two warehouses at one instant place no more than the shop holds of it.
 *
 * Needs a real MySQL or MariaDB: SQLite in memory is private to one process. It was red on MySQL 8 alone, where a question about the schema asked before
 * the lock is a read that hides what the other placement committed.
 */
class WarehousePlacementConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->dropTheTables();
        Schema::create('products', static function (Blueprint $table): void {
            $table->id();
            $table->integer('current_stock')->default(0);
        });
        Schema::create('warehouse_stock', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id')->index('ws_product_idx');
            $table->integer('quantity')->default(0);
            $table->timestamps();
            $table->unique(['warehouse_id', 'product_id']);
        });
    }

    protected function tearDown(): void
    {
        if (ConcurrentRunner::available()) {
            $this->dropTheTables();
        }
        parent::tearDown();
    }

    private function dropTheTables(): void
    {
        Schema::dropIfExists('warehouse_stock');
        Schema::dropIfExists('products');
    }

    public function test_two_placements_at_one_instant_place_no_more_than_the_shop_holds(): void
    {
        $product = DB::table('products')->insertGetId(['current_stock' => 10]);

        $reports = ConcurrentRunner::run('stock.place_in_a_warehouse', [
            ['warehouse' => 1, 'product' => $product, 'quantity' => 6],
            ['warehouse' => 2, 'product' => $product, 'quantity' => 6],
        ]);

        foreach ($reports as $index => $report) {
            $this->assertTrue($report['ok'], "worker {$index}: " . ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
        }
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes ran at the same time');
        $this->assertCount(1, array_filter(array_column($reports, 'result')), 'the second placement has four units to place and asks for six');
        $this->assertSame(6, (int) DB::table('warehouse_stock')->sum('quantity'));
    }
}
