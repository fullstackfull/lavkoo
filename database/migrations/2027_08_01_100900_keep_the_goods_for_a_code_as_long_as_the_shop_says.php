<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * For how many hours a shop keeps the goods of somebody who was given a code to pay with, by way to pay, and for which payment units are kept. Empty is as it
 * was: the minutes of the whole shop, by shopper.
 */
return new class extends Migration
{
    private const WAYS = 'payment_account_ways';

    private const HOLDS = 'checkout_holds';

    private const INDEX = 'checkout_holds_attempt_idx';

    public function up(): void
    {
        if (Schema::hasTable(self::WAYS) && !Schema::hasColumn(self::WAYS, 'hold_hours')) {
            Schema::table(self::WAYS, static fn (Blueprint $table) => $table->unsignedSmallInteger('hold_hours')->nullable());
        }
        if (Schema::hasTable(self::HOLDS) && !Schema::hasColumn(self::HOLDS, 'attempt_id')) {
            Schema::table(self::HOLDS, static fn (Blueprint $table) => $table->string('attempt_id', 64)->nullable());
        }
        if (Schema::hasTable(self::HOLDS) && !Schema::hasIndex(self::HOLDS, self::INDEX)) {
            Schema::table(self::HOLDS, static fn (Blueprint $table) => $table->index('attempt_id', self::INDEX));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::WAYS) && Schema::hasColumn(self::WAYS, 'hold_hours')) {
            if (DB::table(self::WAYS)->whereNotNull('hold_hours')->exists()) {
                throw new RuntimeException('A shop chose how long it keeps goods for a payment code. Rolling this migration back would forget it.');
            }
            Schema::table(self::WAYS, static fn (Blueprint $table) => $table->dropColumn('hold_hours'));
        }
        if (Schema::hasTable(self::HOLDS) && Schema::hasColumn(self::HOLDS, 'attempt_id')) {
            Schema::table(self::HOLDS, static function (Blueprint $table): void {
                $table->dropIndex(self::INDEX);
                $table->dropColumn('attempt_id');
            });
        }
    }
};
