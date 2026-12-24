<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The money of the market whose points a row moves (E-05, e:119). A point has no currency of its own, but it is earned on an amount and turned
 * back into one, and the market's rate for both is points per ONE UNIT OF THIS MONEY: a row that names it says what its points were worth
 * without anybody asking the settings of a later day.
 *
 * Additive and nullable, appended without a position or an index; a row that exists stays empty. Nothing writes it until this has run
 * (App\Services\Storefront\LedgerAttribution asks the table first).
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('loyalty_point_transactions') || Schema::hasColumn('loyalty_point_transactions', 'currency_code')) {
            return;
        }

        Schema::table('loyalty_point_transactions', function (Blueprint $table): void {
            $table->string('currency_code', 8)->nullable();
        });
    }

    /** What a row's points were counted against cannot be worked out again, so it is refused while any row says it. */
    public function down(): void
    {
        if (!Schema::hasTable('loyalty_point_transactions') || !Schema::hasColumn('loyalty_point_transactions', 'currency_code')) {
            return;
        }

        if (DB::table('loyalty_point_transactions')->whereNotNull('currency_code')->exists()) {
            throw new RuntimeException('Rows of loyalty_point_transactions name their currency. Rolling this migration back would forget it.');
        }

        Schema::table('loyalty_point_transactions', function (Blueprint $table): void {
            $table->dropColumn('currency_code');
        });
    }
};
