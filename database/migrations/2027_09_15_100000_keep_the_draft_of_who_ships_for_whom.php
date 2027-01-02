<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The rules of who ships for whom while somebody is still writing them. Nothing reads them to ship anything: they count once they are put into force.
 *
 * No table that stands can hold them: the versions of the rules are only ever added to and the last one is in force at once, so half a draft kept there
 * would ship parcels; and a setting keeps neither who wrote it nor on which version it was based, by which two people are kept from undoing each other.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('who_ships_drafts')) {
            return;
        }

        Schema::create('who_ships_drafts', static function (Blueprint $table): void {
            $table->id();
            // One draft for the shop, so that two people see each other's work and not two halves of it.
            $table->unsignedTinyInteger('place')->default(1)->unique();
            $table->unsignedInteger('based_on')->default(0);
            $table->longText('rules');
            $table->unsignedBigInteger('written_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('who_ships_drafts');
    }
};
