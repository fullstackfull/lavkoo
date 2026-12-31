<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the shop has to know to say what to order: how long a supplier takes and in which money, what a supplier sends at least and in which cartons, how
 * fast each kind of a product sells, and when it could not sell because none was left.
 *
 * **Additive.** Nothing is read from here while the suggestions are off. A line of an order to a supplier may now name its kind; a line without one is
 * received as before.
 */
return new class extends Migration
{
    private const OF_A_SUPPLIER = ['delivery_days', 'currency'];

    public function up(): void
    {
        if (Schema::hasTable('suppliers')) {
            if (!Schema::hasColumn('suppliers', 'delivery_days')) {
                Schema::table('suppliers', static function (Blueprint $table): void {
                    $table->unsignedSmallInteger('delivery_days')->nullable();
                });
            }
            if (!Schema::hasColumn('suppliers', 'currency')) {
                Schema::table('suppliers', static function (Blueprint $table): void {
                    $table->string('currency', 10)->nullable();
                });
            }
        }

        if (Schema::hasTable('purchase_order_items') && !Schema::hasColumn('purchase_order_items', 'variant')) {
            Schema::table('purchase_order_items', static function (Blueprint $table): void {
                $table->string('variant', 191)->nullable();
            });
        }

        if (!Schema::hasTable('purchase_terms')) {
            Schema::create('purchase_terms', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('supplier_id')->index('purchase_terms_supplier_idx');
                $table->unsignedInteger('smallest_order')->nullable();
                $table->unsignedInteger('carton_of')->nullable();
                $table->boolean('is_usual')->default(false);
                $table->timestamps();
                $table->unique(['product_id', 'supplier_id'], 'purchase_terms_product_unique');
            });
        }

        if (!Schema::hasTable('sales_paces')) {
            Schema::create('sales_paces', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->string('variant', 191)->default('');
                $table->unsignedInteger('sold_30')->default(0);
                $table->unsignedInteger('sold_90')->default(0);
                $table->unsignedSmallInteger('days_30')->default(0);
                $table->unsignedSmallInteger('days_90')->default(0);
                $table->date('counted_on')->index('sales_paces_counted_idx');
                $table->unique(['product_id', 'variant'], 'sales_paces_kind_unique');
            });
        }

        if (!Schema::hasTable('empty_shelves')) {
            Schema::create('empty_shelves', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->string('variant', 191)->default('');
                $table->date('empty_from');
                $table->date('empty_until')->nullable()->index('empty_shelves_until_idx');
                $table->index(['product_id', 'variant'], 'empty_shelves_kind_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['empty_shelves', 'sales_paces', 'purchase_terms'] as $table) {
            Schema::dropIfExists($table);
        }

        if (Schema::hasTable('purchase_order_items') && Schema::hasColumn('purchase_order_items', 'variant')) {
            Schema::table('purchase_order_items', static function (Blueprint $table): void {
                $table->dropColumn('variant');
            });
        }

        foreach (self::OF_A_SUPPLIER as $column) {
            if (Schema::hasTable('suppliers') && Schema::hasColumn('suppliers', $column)) {
                Schema::table('suppliers', static function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
