<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A town whose area has its name at the same spot is offered once, as the area. The town says as which one, so that the area is found by the names of both. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('geo_places') && !Schema::hasColumn('geo_places', 'offered_as_id')) {
            Schema::table('geo_places', static function (Blueprint $table): void {
                $table->unsignedBigInteger('offered_as_id')->nullable();
                $table->index('offered_as_id', 'geo_places_offered_as_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('geo_places') && Schema::hasColumn('geo_places', 'offered_as_id')) {
            Schema::table('geo_places', static fn (Blueprint $table) => $table->dropIndex('geo_places_offered_as_idx'));
            Schema::table('geo_places', static fn (Blueprint $table) => $table->dropColumn('offered_as_id'));
        }
    }
};
