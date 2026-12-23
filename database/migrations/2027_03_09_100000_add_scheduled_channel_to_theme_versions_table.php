<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which surface a SCHEDULED publish is for: the website, the apps, or both (f:71).
 *
 * `publish_at` said when a draft goes live and nothing said where, so a website design scheduled for tomorrow replaced the apps' design as well.
 * Null means both, which is what every schedule set so far means. Read only while `gcc.theme.publish_per_channel` is on.
 */
return new class extends Migration
{
    private const TABLE = 'theme_versions';

    private const COLUMN = 'scheduled_channel';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->string(self::COLUMN, 8)->nullable();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropColumn(self::COLUMN);
        });
    }
};
