<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a coupon applies to, beyond the seller it already names (I1-13, GCC-17).
 *
 * `coupons` has carried `seller_id` since it was written -- null for the shop's own goods, 0 for every seller, an id for one seller -- and
 * nothing else. So a coupon could not be limited to a product, a category or a brand at all, and the plan's rule that each store has its
 * own eligible items had nowhere to be written down.
 *
 * ONE additive nullable column rather than a table, because the rule is read whole and never queried across: a coupon's eligible items are
 * decoded once when the coupon is applied and compared against the lines of one cart. A join would buy nothing and cost a table.
 *
 * Additive and nullable. A coupon that exists today keeps the column empty, which means "every line this coupon's seller rule already
 * covers" -- exactly what every coupon on this platform does now -- so a shop that has not switched the rules on discounts precisely what
 * it discounted before. Nothing writes the column until somebody limits a coupon.
 *
 * `coupons` comes from the installation dump rather than from a migration, so a database without the dump has no such table and this does
 * nothing at all. No index: the column is never a search key, only a value read off a coupon the code already holds.
 */
return new class extends Migration {
    private const TABLE = 'coupons';

    private const COLUMN = 'eligible_items';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, static fn (Blueprint $table) => $table->text(self::COLUMN)->nullable());
    }

    /** Dropping the column would forget what a coupon applies to, which cannot be worked out again, so it is refused while any coupon says. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        if (DB::table(self::TABLE)->whereNotNull(self::COLUMN)->exists()) {
            throw new RuntimeException('Coupons name the items they apply to. Rolling this migration back would forget which.');
        }

        Schema::table(self::TABLE, static fn (Blueprint $table) => $table->dropColumn(self::COLUMN));
    }
};
