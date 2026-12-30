<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Written when an order is taken up again and its goods leave the shelf once more: the returns before that moment settled goods of an earlier round
 * and say nothing of the pieces that are out now.
 */
return new class extends Migration
{
    private const TABLE = 'return_shipments';

    private const COLUMN = 'round_closed_at';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, static fn (Blueprint $table) => $table->timestamp(self::COLUMN)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, static fn (Blueprint $table) => $table->dropColumn(self::COLUMN));
        }
    }
};
