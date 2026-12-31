<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A file with the settings of the profiles of another shop: what it says, what stood here before it and what it wrote. `profile_setting_revisions` cannot hold it, because
 * a revision is one state of one sheet, and a file changes several sheets, the types and what they are called at once, and is taken back at once.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('profile_setting_files')) {
            Schema::create('profile_setting_files', static function (Blueprint $table): void {
                $table->id();
                $table->string('called', 120);
                $table->json('content');
                $table->json('before')->nullable();
                $table->json('after')->nullable();
                $table->unsignedBigInteger('brought_by')->nullable();
                $table->dateTime('agreed_at')->nullable();
                $table->unsignedBigInteger('agreed_by')->nullable();
                $table->dateTime('taken_back_at')->nullable();
                $table->unsignedBigInteger('taken_back_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_setting_files');
    }
};
