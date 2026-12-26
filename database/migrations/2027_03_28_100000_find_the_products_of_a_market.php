<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every list of the shop asks for the products of one market, and no index began with the market: with sixteen thousand products in eight markets each question read the whole
 * table. An installation whose products are not kept per market, or whose table has such an index already under any name, is left as it is. The index that keeps a code unique inside a market
 * is not such an index: it begins with the market and says nothing of what is on sale. `docs/final-validation/evidence/market-index.md` has the times at 208,000 products.
 */
return new class extends Migration {
    private const INDEX = 'products_of_a_market_index';

    private const COLUMNS = ['storefront_country', 'status', 'request_status'];

    public function up(): void
    {
        $isFound = array_any(Schema::getIndexes('products'), static fn (array $index): bool => array_slice($index['columns'], 0, 2) === array_slice(self::COLUMNS, 0, 2));
        if (Schema::hasColumns('products', self::COLUMNS) && !$isFound) {
            Schema::table('products', static fn (Blueprint $table) => $table->index(self::COLUMNS, self::INDEX));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('products', self::INDEX)) {
            Schema::table('products', static fn (Blueprint $table) => $table->dropIndex(self::INDEX));
        }
    }
};
