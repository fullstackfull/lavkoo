<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a guest of the mobile API wrote during the last hours, and from which connection, for the guests whom the shop knows by a number alone: it is
 * all such a guest may read back ({@see \App\Services\Identity\WhatAGuestReadsBack}). Short-lived notes, so nothing is lost with the column.
 */
return new class extends Migration {
    private const TABLE = 'guest_users';

    private const COLUMN = 'read_back';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->text(self::COLUMN)->nullable();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropColumn(self::COLUMN);
        });
    }
};
