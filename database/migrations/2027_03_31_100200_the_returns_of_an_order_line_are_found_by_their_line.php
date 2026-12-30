<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every change of an order's status asks for the returns of its lines, so they are found by an index and not by reading the table. */
return new class extends Migration
{
    private const TABLE = 'return_shipments';

    private const INDEX = 'rs_order_details_idx';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && !Schema::hasIndex(self::TABLE, self::INDEX)) {
            Schema::table(self::TABLE, static fn (Blueprint $table) => $table->index('order_details_id', self::INDEX));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && Schema::hasIndex(self::TABLE, self::INDEX)) {
            Schema::table(self::TABLE, static fn (Blueprint $table) => $table->dropIndex(self::INDEX));
        }
    }
};
