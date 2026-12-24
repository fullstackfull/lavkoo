<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The one market an account to be paid into, a paper, a change of account and a payout may be for (K-V2). Null, on every row of before, is every market.
 *
 * Three of the four tables come from the installation's own dump and not from a migration of this repository. So this does nothing where a table is absent,
 * adds the column only where it is missing, alters nothing else and adds no index.
 */
return new class extends Migration {
    private const TABLES = ['vendor_withdraw_method_infos', 'seller_verification_documents', 'vendor_bank_change_logs', 'vendor_payout_requests'];

    private const COLUMN = 'country';

    public function up(): void
    {
        if (Schema::hasTable('vendor_withdraw_method_infos') && !Schema::hasColumn('vendor_withdraw_method_infos', 'country')) {
            Schema::table('vendor_withdraw_method_infos', static fn (Blueprint $table) => $table->string('country', 2)->nullable());
        }

        if (Schema::hasTable('seller_verification_documents') && !Schema::hasColumn('seller_verification_documents', 'country')) {
            Schema::table('seller_verification_documents', static fn (Blueprint $table) => $table->string('country', 2)->nullable());
        }

        if (Schema::hasTable('vendor_bank_change_logs') && !Schema::hasColumn('vendor_bank_change_logs', 'country')) {
            Schema::table('vendor_bank_change_logs', static fn (Blueprint $table) => $table->string('country', 2)->nullable());
        }

        if (Schema::hasTable('vendor_payout_requests') && !Schema::hasColumn('vendor_payout_requests', 'country')) {
            Schema::table('vendor_payout_requests', static fn (Blueprint $table) => $table->string('country', 2)->nullable());
        }
    }

    /** Without the column an account of one market is every market's, and money would be sent to it from all of them. */
    public function down(): void
    {
        $holding = array_filter(self::TABLES, static fn (string $table): bool => Schema::hasTable($table) && Schema::hasColumn($table, self::COLUMN));

        foreach ($holding as $table) {
            if (DB::table($table)->whereNotNull(self::COLUMN)->exists()) {
                throw new RuntimeException("Rows of {$table} name the market they are for. Rolling this migration back would make them every market's.");
            }
        }

        foreach ($holding as $table) {
            Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->dropColumn(self::COLUMN));
        }
    }
};
