<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every product card asks for the reviews and the wishes of its product, and neither table had an index that begins with the product: the home page of a shop with fifteen thousand products
 * and four thousand reviews read all of them for each card. An installation whose table has such an index already, under any name, is left as it is.
 */
return new class extends Migration {
    private const OF_REVIEWS = 'reviews_of_a_product_index';
    private const OF_WISHES = 'wishlists_of_a_product_index';

    public function up(): void
    {
        if (Schema::hasColumns('reviews', ['product_id', 'status']) && !$this->isFoundByItsProduct('reviews')) {
            Schema::table('reviews', fn (Blueprint $table) => $table->index(['product_id', 'status'], self::OF_REVIEWS));
        }

        if (Schema::hasColumn('wishlists', 'product_id') && !$this->isFoundByItsProduct('wishlists')) {
            Schema::table('wishlists', fn (Blueprint $table) => $table->index(['product_id'], self::OF_WISHES));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('reviews', self::OF_REVIEWS)) {
            Schema::table('reviews', fn (Blueprint $table) => $table->dropIndex(self::OF_REVIEWS));
        }

        if (Schema::hasIndex('wishlists', self::OF_WISHES)) {
            Schema::table('wishlists', fn (Blueprint $table) => $table->dropIndex(self::OF_WISHES));
        }
    }

    private function isFoundByItsProduct(string $table): bool
    {
        return array_any(Schema::getIndexes($table), static fn (array $index): bool => $index['columns'][0] === 'product_id');
    }
};
