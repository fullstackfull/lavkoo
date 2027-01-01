<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where a warehouse stands, by the numbers of the address lists. Its written address stays as it is. */
return new class extends Migration
{
    private const COLUMNS = ['country_code', 'region_id', 'city_id'];

    public function up(): void
    {
        if (!Schema::hasTable('warehouses')) {
            return;
        }
        foreach (self::COLUMNS as $column) {
            if (!Schema::hasColumn('warehouses', $column)) {
                Schema::table('warehouses', static fn (Blueprint $table) => $column === 'country_code'
                    ? $table->string($column, 2)->nullable()
                    : $table->unsignedBigInteger($column)->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $column) {
            if (Schema::hasColumn('warehouses', $column)) {
                Schema::table('warehouses', static fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
