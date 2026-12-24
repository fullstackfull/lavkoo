<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * From which day a company numbers its invoices, and in which shape (the owner's decision 1 of 2026-12-24; GCC-13, D1-03).
 *
 * A company has the key of its series already. The day is what keeps the invoices that were handed out: an order placed before it prints its order number, as it
 * did, and only an order placed from that day on takes a number of the series. The shape is the company's where its country asks for one of its own, and the
 * platform's (`gcc.invoice.series.format`) where it is empty.
 *
 * Additive: both columns are nullable, and a company that names no day numbers nothing, which is every company until the operator says otherwise.
 */
return new class extends Migration
{
    private const TABLE = 'legal_entities';

    private const FROM = 'invoices_numbered_from';

    private const FORMAT = 'invoice_number_format';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (!Schema::hasColumn(self::TABLE, self::FROM)) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->date(self::FROM)->nullable());
        }

        if (!Schema::hasColumn(self::TABLE, self::FORMAT)) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->string(self::FORMAT, 64)->nullable());
        }
    }

    /** Without its day a company stops in the middle of its series, so the columns stay while one of them has begun. */
    public function down(): void
    {
        if (Schema::hasColumn(self::TABLE, self::FROM) && DB::table(self::TABLE)->whereNotNull(self::FROM)->exists()) {
            throw new RuntimeException('A company numbers its invoices. Rolling this migration back would stop its series and forget where it began.');
        }

        foreach ([self::FROM, self::FORMAT] as $column) {
            if (Schema::hasColumn(self::TABLE, $column)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
