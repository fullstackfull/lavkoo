<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every product card asks for the reviews and the wishes of its product, and neither table had an index that begins with the product: the home page of a shop with fifteen thousand products
 * and four thousand reviews read all of them for each card. An installation whose table has such an index already, under any name, is left as it is.
 */
return new class extends Migration {
    private const INDEXES = [
        'reviews' => ['reviews_of_a_product_index', ['product_id', 'status']],
        'wishlists' => ['wishlists_of_a_product_index', ['product_id']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => [$index, $columns]) {
            if (Schema::hasColumns($name, $columns) && !$this->isFoundByItsProduct($name)) {
                Schema::table($name, fn (Blueprint $table) => $table->index($columns, $index));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $name => [$index]) {
            if (Schema::hasIndex($name, $index)) {
                Schema::table($name, fn (Blueprint $table) => $table->dropIndex($index));
            }
        }
    }

    private function isFoundByItsProduct(string $table): bool
    {
        return array_any(Schema::getIndexes($table), static fn (array $index): bool => $index['columns'][0] === 'product_id');
    }
};
