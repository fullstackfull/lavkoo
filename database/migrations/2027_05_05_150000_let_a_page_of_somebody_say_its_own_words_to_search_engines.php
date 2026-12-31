<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a page of somebody says of itself to search engines and to whoever is sent its address: a title, a sentence and a picture, each only where it differs from the page.
 * The other languages of the two words stand in `translations`, as those of the name do.
 *
 * **Additive.** Four new columns, empty: a page without them says what it said before.
 */
return new class extends Migration {
    private const COLUMNS = ['search_title', 'search_text', 'search_picture', 'search_picture_storage_type'];

    public function up(): void
    {
        if (!Schema::hasTable('public_profiles') || Schema::hasColumn('public_profiles', self::COLUMNS[0])) {
            return;
        }
        Schema::table('public_profiles', static function (Blueprint $table): void {
            $table->string('search_title', 120)->nullable();
            $table->string('search_text', 320)->nullable();
            $table->string('search_picture', 191)->nullable();
            $table->string('search_picture_storage_type', 20)->nullable();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('public_profiles', self::COLUMNS[0])) {
            return;
        }
        if (DB::table('public_profiles')->whereNotNull('search_title')->orWhereNotNull('search_text')->orWhereNotNull('search_picture')->exists()) {
            throw new RuntimeException('What the pages of this shop say to search engines is written here alone. Rolling this migration back would lose it.');
        }
        Schema::table('public_profiles', static fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }
};
