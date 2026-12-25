<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which picture of the theme library a cropped one was cut from, so the media manager can go back to the original and never lets it be deleted under the crop.
 *
 * **Additive.** One nullable column. Pictures cropped before it say nothing about where they came from, and until it is there the manager offers no way back.
 */
return new class extends Migration
{
    private const TABLE = 'theme_assets';

    private const COLUMN = 'cropped_from_id';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->unsignedBigInteger(self::COLUMN)->nullable()->index();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropIndex([self::COLUMN]);
            $table->dropColumn(self::COLUMN);
        });
    }
};
