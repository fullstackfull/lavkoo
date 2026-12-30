<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A basket is read by its customer, changed by its group and cleared by its product, and neither of its tables had an index but the row's own number: each of
 * these read every basket of the shop, and a change held the rows it read, so two customers at the checkout stood in each other's way.
 * Additive: a table that has such an index already under any name is left as it is, and no row changes.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumns('carts', ['customer_id', 'is_guest', 'cart_group_id', 'product_id'])) {
            Schema::table('carts', static function (Blueprint $table): void {
                if (!self::isFoundBy('carts', ['customer_id', 'is_guest'])) {
                    $table->index(['customer_id', 'is_guest'], 'carts_of_one_customer_index');
                }
                if (!self::isFoundBy('carts', ['cart_group_id'])) {
                    $table->index(['cart_group_id'], 'carts_of_one_group_index');
                }
                if (!self::isFoundBy('carts', ['product_id'])) {
                    $table->index(['product_id'], 'carts_of_one_product_index');
                }
            });
        }

        if (Schema::hasColumn('cart_shippings', 'cart_group_id') && !self::isFoundBy('cart_shippings', ['cart_group_id'])) {
            Schema::table('cart_shippings', static fn (Blueprint $table) => $table->index(['cart_group_id'], 'cart_shippings_of_one_group_index'));
        }
    }

    public function down(): void
    {
        foreach (['carts_of_one_customer_index', 'carts_of_one_group_index', 'carts_of_one_product_index'] as $index) {
            if (Schema::hasTable('carts') && Schema::hasIndex('carts', $index)) {
                Schema::table('carts', static fn (Blueprint $table) => $table->dropIndex($index));
            }
        }

        if (Schema::hasTable('cart_shippings') && Schema::hasIndex('cart_shippings', 'cart_shippings_of_one_group_index')) {
            Schema::table('cart_shippings', static fn (Blueprint $table) => $table->dropIndex('cart_shippings_of_one_group_index'));
        }
    }

    /** @param list<string> $columns */
    private static function isFoundBy(string $table, array $columns): bool
    {
        return array_any(Schema::getIndexes($table), static fn (array $index): bool => array_slice($index['columns'], 0, count($columns)) === $columns);
    }
};
