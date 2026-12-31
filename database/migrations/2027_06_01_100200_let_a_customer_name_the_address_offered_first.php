<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The one saved address a customer wants to be offered first. */
return new class extends Migration
{
    private const TABLE = 'shipping_addresses';
    private const COLUMN = 'is_default';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, static fn (Blueprint $table) => $table->boolean(self::COLUMN)->default(false));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, static fn (Blueprint $table) => $table->dropColumn(self::COLUMN));
        }
    }
};
