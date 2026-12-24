<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The company whose money a settlement pays and a payout takes (E-17.2). The seller's ledger names it on every entry; the two papers drawn from that ledger
 * did not, so nobody reading one could say which company owed it.
 *
 * Neither table has a migration in this repository: each came from the installation's own dump. So this does nothing where a table is absent, adds the
 * column only where it is missing, alters nothing else and adds no index. It is null on every row of before, which is read as it always was.
 */
return new class extends Migration {
    private const TABLES = ['vendor_settlements', 'vendor_payout_requests'];

    private const COLUMN = 'legal_entity_id';

    public function up(): void
    {
        if (Schema::hasTable('vendor_settlements') && !Schema::hasColumn('vendor_settlements', 'legal_entity_id')) {
            Schema::table('vendor_settlements', static fn (Blueprint $table) => $table->unsignedBigInteger('legal_entity_id')->nullable());
        }

        if (Schema::hasTable('vendor_payout_requests') && !Schema::hasColumn('vendor_payout_requests', 'legal_entity_id')) {
            Schema::table('vendor_payout_requests', static fn (Blueprint $table) => $table->unsignedBigInteger('legal_entity_id')->nullable());
        }
    }

    /** Which company a paper of money belongs to cannot be worked out again, so nothing is dropped while one of either kind names it. */
    public function down(): void
    {
        $holding = array_filter(self::TABLES, static fn (string $table): bool => Schema::hasTable($table) && Schema::hasColumn($table, self::COLUMN));

        foreach ($holding as $table) {
            if (DB::table($table)->whereNotNull(self::COLUMN)->exists()) {
                throw new RuntimeException("Rows of {$table} name a selling company. Rolling this migration back would forget whose money they are.");
            }
        }

        foreach ($holding as $table) {
            Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->dropColumn(self::COLUMN));
        }
    }
};
