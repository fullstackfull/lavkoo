<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How the public profiles behave and what they are called. A row of `profile_setting_sheets` holds only what differs from the step above it (shop, theme, type,
 * profile), once as it is in force and once as a draft nobody sees; `profile_setting_revisions` keeps every published state, so one can go back.
 * `profile_names` holds the shop's own words, and where it has none the shipped ones are read.
 *
 * **Additive.** Three new tables, empty: without a row every setting is the shipped one, and the shipped one is off.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('profile_setting_sheets')) {
            Schema::create('profile_setting_sheets', static function (Blueprint $table): void {
                $table->id();
                $table->string('scope', 10);
                $table->unsignedBigInteger('scope_id')->default(0);
                $table->string('storefront_country', 2)->default('');
                $table->json('live');
                $table->json('draft')->nullable();
                $table->unsignedInteger('revision')->default(0);
                $table->dateTime('publish_at')->nullable()->index();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['scope', 'scope_id', 'storefront_country'], 'profile_setting_sheets_once_unique');
            });
        }

        if (!Schema::hasTable('profile_setting_revisions')) {
            Schema::create('profile_setting_revisions', static function (Blueprint $table): void {
                $table->id();
                $table->foreignId('sheet_id')->constrained('profile_setting_sheets')->cascadeOnDelete();
                $table->unsignedInteger('revision');
                $table->json('values');
                $table->unsignedBigInteger('changed_by')->nullable();
                $table->timestamps();
                $table->unique(['sheet_id', 'revision'], 'profile_setting_revisions_once_unique');
            });
        }

        if (!Schema::hasTable('profile_names')) {
            Schema::create('profile_names', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('type_id')->default(0);
                $table->string('storefront_country', 2)->default('');
                $table->string('place', 40);
                $table->string('form', 12);
                $table->string('locale', 12);
                $table->string('value', 191);
                $table->timestamps();
                $table->unique(['type_id', 'storefront_country', 'place', 'form', 'locale'], 'profile_names_once_unique');
            });
        }
    }

    /** What the shop decided and called its people exists nowhere else, so a table that holds any is not dropped. */
    public function down(): void
    {
        foreach (['profile_setting_sheets', 'profile_names'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("What this shop decided about its public profiles is kept in {$table}. Rolling this migration back would lose it.");
            }
        }

        foreach (['profile_names', 'profile_setting_revisions', 'profile_setting_sheets'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
