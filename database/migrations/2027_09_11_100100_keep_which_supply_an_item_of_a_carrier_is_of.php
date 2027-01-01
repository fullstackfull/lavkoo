<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A supplier lists goods of more than one supply, and they do not travel alike: what M5AZN sends from China goes without cash and in a parcel
 * of its own. An item says nothing about it by itself, only the list it was asked for does, so that word is kept beside it. Null is an item
 * from before, or one nobody fetched: nothing is assumed of it.
 */
return new class extends Migration {
    private const TABLE = 'provider_catalog_items';

    private const COLUMN = 'product_type';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->string('product_type', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropColumn(self::COLUMN);
            });
        }
    }
};
