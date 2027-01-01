<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a shop says of a place its goods stand in. It holds no figure of stock: those stay where they are counted. `inventory_locations` is written by every connector that reads a count, and a rule of the shop must not be changed by one. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('stock_place_rules')) {
            Schema::create('stock_place_rules', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('inventory_location_id')->unique();
                // The same shelf seen a second time, in Odoo or at a company: shown beside it and never added to it.
                $table->unsignedBigInteger('image_of_location_id')->nullable()->index();
                // Whose the goods are, where that is somebody else than the shop: seller:7, supplier:m5azn.
                $table->string('goods_of', 60)->default('');
                $table->unsignedInteger('trusted_hours')->nullable();
                $table->unsignedInteger('shortest_life_days')->nullable();
                $table->boolean('stops_when_old')->default(false);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_place_rules');
    }
};
