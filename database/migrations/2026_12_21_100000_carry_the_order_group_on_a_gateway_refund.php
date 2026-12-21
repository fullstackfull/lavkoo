<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The order GROUP a gateway refund belongs to (D2-15, open financial decision 7, option 7A).
 *
 * `myfatoorah_refunds.order_id` is a single column and a multi-vendor basket is one order PER VENDOR under one
 * `orders.order_group_id`, so a refund of such a payment could name no order at all: naming one of three would file it against an
 * arbitrary vendor's sale, and a wrong link on a refund is worse than none. That was the safe default and not the answer, because the
 * row somebody reads a year later to answer "was this customer paid back, and for what" could not answer it.
 *
 * The owner delegated the open decisions on 2026-12-20 and 7A was taken: record the GROUP. This column is additive and nullable, so
 * every row that exists keeps exactly what it says and nothing is back-filled.
 *
 * It mirrors `orders.order_group_id`, which is a `string` with the default `def-order-group`
 * (`2021_10_04_153201_add_col_to_order_table.php`) -- NOT an integer, and that default is the reason
 * `App\Services\Refund\GatewayRefundLink` refuses to record it: a placeholder every order carries names no purchase, so writing it
 * here would be a link that looks like one and is not.
 *
 * **The index is named, and `down()` drops it before the column.** SQLite refuses `drop column` while an index still names the column
 * ("error in index ... after drop column"), so a migration that adds an indexed column and drops only the column cannot be rolled back
 * on that engine at all. Measured by {@see \Tests\Feature\Migrations\EveryColumnAddedToOurOwnTablesRollsBackTest}, which walks this
 * file's up/down/up; the first version of it was written with a bare `->index()` and that walk is what caught it.
 */
return new class extends Migration {
    private const TABLE = 'myfatoorah_refunds';

    private const COLUMN = 'order_group_id';

    private const INDEX = 'myfatoorah_refunds_order_group_id_index';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (!Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->string(self::COLUMN)->nullable()->after('order_id');
            });
        }

        if (!Schema::hasIndex(self::TABLE, self::INDEX)) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->index(self::COLUMN, self::INDEX);
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (Schema::hasIndex(self::TABLE, self::INDEX)) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->dropIndex(self::INDEX);
            });
        }

        if (Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->dropColumn(self::COLUMN);
            });
        }
    }
};
