<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Why a person gave one return to a company by hand. The choice itself stands in a column too short for a sentence, so the sentence has its own. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('who_ships_returns') && !Schema::hasColumn('who_ships_returns', 'choice_why')) {
            Schema::table('who_ships_returns', static function (Blueprint $table): void {
                $table->string('choice_why', 500)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('who_ships_returns') && Schema::hasColumn('who_ships_returns', 'choice_why')) {
            Schema::table('who_ships_returns', static function (Blueprint $table): void {
                $table->dropColumn('choice_why');
            });
        }
    }
};
