<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which kind of a product a batch is of, which warehouse it stands in, and every unit that went into or out of one.
 *
 * **Additive.** Two empty columns and one new table. The only rows written are the shop of the batches that never said whose they are, taken from their product.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('product_batches')) {
            if (!Schema::hasColumn('product_batches', 'variant')) {
                Schema::table('product_batches', static fn (Blueprint $table) => $table->string('variant', 191)->default(''));
            }
            if (!Schema::hasColumn('product_batches', 'warehouse_id')) {
                Schema::table('product_batches', static fn (Blueprint $table) => $table->unsignedBigInteger('warehouse_id')->nullable()->index('pb_warehouse_idx'));
            }
            if (Schema::hasColumn('product_batches', 'seller_id') && Schema::hasColumns('products', ['added_by', 'user_id'])) {
                $ofSellers = DB::table('products')->where('added_by', 'seller')->whereIn('id', DB::table('product_batches')->whereNull('seller_id')->select('product_id'));
                foreach ($ofSellers->pluck('user_id', 'id') as $productId => $sellerId) {
                    DB::table('product_batches')->whereNull('seller_id')->where('product_id', $productId)->update(['seller_id' => $sellerId]);
                }
            }
        }

        if (!Schema::hasTable('batch_movements')) {
            Schema::create('batch_movements', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('batch_id');
                $table->unsignedBigInteger('warehouse_id')->nullable();
                $table->string('variant', 191)->default('');
                $table->integer('units');
                $table->string('cause', 20);
                $table->unsignedBigInteger('order_id')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['batch_id', 'order_id'], 'bm_batch_order_idx');
                $table->index(['order_id', 'product_id'], 'bm_order_product_idx');
                $table->index('product_id', 'bm_product_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('batch_movements');
        foreach (['warehouse_id', 'variant'] as $column) {
            if (Schema::hasColumn('product_batches', $column)) {
                Schema::table('product_batches', static function (Blueprint $table) use ($column): void {
                    if ($column === 'warehouse_id') {
                        $table->dropIndex('pb_warehouse_idx');
                    }
                    $table->dropColumn($column);
                });
            }
        }
    }
};
