<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The place of an address in the directory of the world, apart from `city_id`, which is a number of the older list and the one the carriers are linked to. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shipping_addresses') && !Schema::hasColumn('shipping_addresses', 'geo_place_id')) {
            Schema::table('shipping_addresses', static fn (Blueprint $table) => $table->unsignedBigInteger('geo_place_id')->nullable());
        }

        if (Schema::hasTable('warehouses') && !Schema::hasColumn('warehouses', 'geo_place_id')) {
            Schema::table('warehouses', static fn (Blueprint $table) => $table->unsignedBigInteger('geo_place_id')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('shipping_addresses') && Schema::hasColumn('shipping_addresses', 'geo_place_id')) {
            Schema::table('shipping_addresses', static fn (Blueprint $table) => $table->dropColumn('geo_place_id'));
        }

        if (Schema::hasTable('warehouses') && Schema::hasColumn('warehouses', 'geo_place_id')) {
            Schema::table('warehouses', static fn (Blueprint $table) => $table->dropColumn('geo_place_id'));
        }
    }
};
