<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which channel a theme version was published FOR: the website, the apps, or both (F-02).
 *
 * A theme version is published or it is not, and `ThemeManager::publish()` archives every other published version of the theme — so a
 * storefront cannot put a new design on its website while its apps keep the one they have, which is the ordinary way a shop releases a
 * redesign: the web first, the apps when their release goes out.
 *
 * `published_channel` is **nullable, and null means BOTH**, which is what every version published so far means and what every publish
 * means until the owner switches the feature on. A version published for one channel carries `web` or `app`, and the live version of a
 * channel is then the one published for that channel, or the one published for both.
 *
 * Additive, and dormant twice over: the column starts null on every row, and `gcc.theme.publish_per_channel` ships off, so the resolver
 * ignores the column entirely and `publish()` behaves byte for byte as it does today.
 */
return new class extends Migration
{
    private const TABLE = 'theme_versions';

    private const COLUMN = 'published_channel';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            // Null is "both", so every existing row keeps its exact meaning without being written to.
            $table->string(self::COLUMN, 8)->nullable()->after('status');
            $table->index(['theme_id', 'status', self::COLUMN], 'theme_versions_live_per_channel_index');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropIndex('theme_versions_live_per_channel_index');
            $table->dropColumn(self::COLUMN);
        });
    }
};
