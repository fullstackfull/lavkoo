<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which shop added a customer (A2-10).
 *
 * A shop may serve a customer who has an order of their own in it, and a customer the shop has just added has none: they were typed in at the till in
 * order to be sold to. Nothing said who had added them, so a rule that reads orders alone could never give such a customer their first one. This column
 * is that record, written by both of a seller's ways to add a customer -- the panel's till and the seller app's.
 *
 * Additive, and nothing that exists is touched. NULL is every account that registered itself, came from a checkout, was added by the platform's staff, or
 * was added by a shop before this column existed; none of those can be told apart now, so no row is filled in. Indexed, because every one of a seller's
 * customer lookups narrows by it.
 */
return new class extends Migration {
    private const TABLE = 'users';

    private const COLUMN = 'added_by_seller_id';

    private const INDEX = 'users_added_by_seller_id_index';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->unsignedBigInteger(self::COLUMN)->nullable();
            $table->index(self::COLUMN, self::INDEX);
        });
    }

    /** Refused while any account names a shop: which shop added a customer is recorded here and nowhere else. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        if (DB::table(self::TABLE)->whereNotNull(self::COLUMN)->exists()) {
            throw new RuntimeException(
                'Customer accounts name the shop that added them. Rolling this migration back would forget which, and it is recorded nowhere else.',
            );
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            if (Schema::hasIndex(self::TABLE, self::INDEX)) {
                $table->dropIndex(self::INDEX);
            }

            $table->dropColumn(self::COLUMN);
        });
    }
};
