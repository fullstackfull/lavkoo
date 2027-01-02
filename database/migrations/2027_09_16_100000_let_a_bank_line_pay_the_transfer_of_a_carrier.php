<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A line of the bank may have paid what a shipping company handed over. The line is kept in one place, and the book of the company reads it there. */
return new class extends Migration {
    private const TABLE = 'channel_bank_uses';

    private const COLUMN = 'carrier_cash_movement_id';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, static fn (Blueprint $table) => $table->unsignedBigInteger(self::COLUMN)->nullable()->index('channel_bank_uses_carrier_idx'));
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }
        if (DB::table(self::TABLE)->whereNotNull(self::COLUMN)->exists()) {
            throw new RuntimeException('What a line of the bank paid to a shipping company is written nowhere else. Rolling this migration back would forget it.');
        }
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropIndex('channel_bank_uses_carrier_idx');
            $table->dropColumn(self::COLUMN);
        });
    }
};
