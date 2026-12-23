<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How much of a sale's commission a refund gave back to the shop's wallet.
 *
 * It is what says how much of the commission is left to give back, so that all the refunds of one order never give back more than it was charged. Null says
 * the refund was paid while `gcc.refunds.the_shop_gets_the_commission_back` was off, which is how it ships: it gave none, and no later refund makes up for
 * it. One paid while it is on that had nothing to give back says 0. The commission is not given back at all until this has run.
 */
return new class extends Migration {
    private const TABLE = 'refund_transactions';

    private const COLUMN = 'commission_given_back';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->decimal(self::COLUMN, 24, 4)->nullable();
        });
    }

    /** What a wallet was given back is written nowhere else, and without it a later refund of the same order would give it back again. */
    public function down(): void
    {
        if (!Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        if (DB::table(self::TABLE)->whereNotNull(self::COLUMN)->exists()) {
            throw new RuntimeException('Refunds here say how much commission they gave back. Rolling back would let a later refund give it back twice.');
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropColumn(self::COLUMN);
        });
    }
};
