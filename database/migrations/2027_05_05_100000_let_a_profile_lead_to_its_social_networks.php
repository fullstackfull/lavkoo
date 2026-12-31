<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The addresses of somebody on the social networks the shop knows, network => address.
 *
 * **Additive.** One new column, empty.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('public_profiles') && !Schema::hasColumn('public_profiles', 'networks')) {
            Schema::table('public_profiles', static fn (Blueprint $table) => $table->json('networks')->nullable());
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('public_profiles', 'networks')) {
            return;
        }
        if (DB::table('public_profiles')->whereNotNull('networks')->exists()) {
            throw new RuntimeException('The addresses of the people of this shop on their networks are written here alone. Rolling this migration back would lose them.');
        }
        Schema::table('public_profiles', static fn (Blueprint $table) => $table->dropColumn('networks'));
    }
};
