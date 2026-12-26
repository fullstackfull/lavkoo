<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The sections and page layouts somebody kept in Theme Studio to use again.
 *
 * A row is a copy of what was on a draft: types, settings and cards, in the words of the theme's own export. It belongs to no version, so publishing, restoring
 * or deleting a theme leaves it alone, and putting one on a page writes new sections and never points at this row. The market is the one it was kept from, which
 * is what decides which employees are shown it.
 *
 * **Additive.** One new table; nothing reads it before somebody keeps something.
 */
return new class extends Migration
{
    private const TABLE = 'theme_saved_parts';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 16);
            $table->string('name', 120);
            $table->string('page', 60)->nullable();
            $table->char('storefront_country', 2)->nullable()->index();
            $table->longText('sections');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    /** What was kept exists nowhere else, so a table that holds any is not dropped. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (DB::table(self::TABLE)->exists()) {
            throw new RuntimeException('Theme Studio keeps saved sections in this table. Rolling this migration back would lose them.');
        }

        Schema::drop(self::TABLE);
    }
};
