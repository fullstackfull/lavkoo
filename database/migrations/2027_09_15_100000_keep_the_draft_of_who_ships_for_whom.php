<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The rules of who ships for whom while somebody is still writing them. Nothing reads them to ship anything: they count once they are put into force. */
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
