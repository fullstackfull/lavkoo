<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What somebody shows beside a product of their list: `media_kind` says whether `media` is the name of a picture, the name of a film, or the address of a film
 * elsewhere, and `media_disk` where the file lies.
 *
 * **Additive.** Three new columns, empty.
 */
return new class extends Migration {
    private const COLUMNS = ['media_kind' => 12, 'media' => 191, 'media_disk' => 20];

    public function up(): void
    {
        if (!Schema::hasTable('profile_collection_products')) {
            return;
        }
        foreach (self::COLUMNS as $column => $length) {
            if (!Schema::hasColumn('profile_collection_products', $column)) {
                Schema::table('profile_collection_products', static fn (Blueprint $table) => $table->string($column, $length)->nullable());
            }
        }
    }

    public function down(): void
    {
        $there = array_values(array_filter(array_keys(self::COLUMNS), static fn (string $column): bool => Schema::hasColumn('profile_collection_products', $column)));
        if ($there === []) {
            return;
        }
        if (in_array('media', $there, true) && DB::table('profile_collection_products')->whereNotNull('media')->exists()) {
            throw new RuntimeException('Which picture or film stands beside a product is written here alone. Rolling this migration back would lose it.');
        }
        Schema::table('profile_collection_products', static fn (Blueprint $table) => $table->dropColumn($there));
    }
};
