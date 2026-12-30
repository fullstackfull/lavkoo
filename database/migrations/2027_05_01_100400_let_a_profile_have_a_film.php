<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The address of a film somebody shows on the public page.
 *
 * **Additive.** One new column, empty.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('public_profiles', 'video_url')) {
            Schema::table('public_profiles', static fn (Blueprint $table) => $table->string('video_url')->nullable());
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('public_profiles', 'video_url')) {
            return;
        }
        if (DB::table('public_profiles')->whereNotNull('video_url')->exists()) {
            throw new RuntimeException('The films of the people of this shop are written here alone. Rolling this migration back would lose them.');
        }
        Schema::table('public_profiles', static fn (Blueprint $table) => $table->dropColumn('video_url'));
    }
};
