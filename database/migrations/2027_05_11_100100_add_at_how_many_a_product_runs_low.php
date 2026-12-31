<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * At how many pieces one product runs low, where it is not the number of its shop, and which goods of the house are low now, so that each is told once.
 *
 * **Additive.** One nullable column and one new table, empty.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('products') && !Schema::hasColumn('products', 'low_stock_at')) {
            Schema::table('products', static function (Blueprint $table): void {
                $table->unsignedInteger('low_stock_at')->nullable();
            });
        }

        if (!Schema::hasTable('low_shelves')) {
            Schema::create('low_shelves', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id')->unique();
                $table->integer('left');
                $table->dateTime('told_at')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('low_shelves');
        if (Schema::hasTable('products') && Schema::hasColumn('products', 'low_stock_at')) {
            Schema::table('products', static function (Blueprint $table): void {
                $table->dropColumn('low_stock_at');
            });
        }
    }
};
