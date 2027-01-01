<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The place of an address in the directory of the world, apart from `city_id`, which is a number of the older list and the one the carriers are linked to. */
return new class extends Migration
{
    private const TABLES = ['shipping_addresses', 'warehouses'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && !Schema::hasColumn($name, 'geo_place_id')) {
                Schema::table($name, static fn (Blueprint $table) => $table->unsignedBigInteger('geo_place_id')->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'geo_place_id')) {
                Schema::table($name, static fn (Blueprint $table) => $table->dropColumn('geo_place_id'));
            }
        }
    }
};
