<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * That a person who looks after a page was written to, and about what, so that nobody gets the same letter twice when a run is repeated. It holds no word of the letter and
 * no address. `newsletter_deliveries` cannot hold it, because each of its rows is an issue of the newsletter of one country, sent to a reader who agreed to it.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('profile_letters')) {
            Schema::create('profile_letters', static function (Blueprint $table): void {
                $table->id();
                $table->foreignId('member_id')->constrained('profile_members')->cascadeOnDelete();
                $table->string('kind', 20);
                $table->string('about', 40);
                $table->timestamps();
                $table->unique(['member_id', 'kind', 'about'], 'profile_letters_once_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_letters');
    }
};
