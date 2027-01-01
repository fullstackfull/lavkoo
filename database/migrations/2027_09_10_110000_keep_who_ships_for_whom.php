<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The owner's rules of who ships for whom. Each saving is a whole new version and none is ever changed; the newest is the one that counts. No table that stands
 * could hold them: a setting keeps only its last value, and the rules one carrier has for its own services cannot name another company.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('who_ships_versions')) {
            return;
        }

        Schema::create('who_ships_versions', static function (Blueprint $table): void {
            $table->id();
            // Two people who save at once meet on this number, and the second is told.
            $table->unsignedInteger('number')->unique();
            $table->longText('rules');
            $table->unsignedInteger('last_rule_id')->default(0);
            $table->unsignedInteger('made_from')->nullable();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('saved_by')->nullable();
            $table->timestamp('saved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('who_ships_versions');
    }
};
