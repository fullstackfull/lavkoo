<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "One account for each country, gateway and environment" asked of the accounts IN USE alone (D2-07).
 *
 * A company may change its merchant at a gateway. The payments the old merchant took are confirmed, settled and given back by the old merchant, with
 * its credentials, so its account has to stay beside the new one, and the key of 2026_11_28_100000 has room for one of the two.
 *
 * `in_use` is 1 for the account a market takes its payments through, switched on or off, and NULL for one whose merchant was replaced. Every engine
 * here counts two nulls in a unique key as different, so a market keeps as many replaced accounts as it had merchants and still has one in use.
 *
 * Nothing is backfilled: the default is 1, which is what every account of today is. Code that runs before this deploy writes no `in_use`, so an
 * account it stores is in use and collides on the wide key as it did on the narrow one.
 *
 * Rolling back is refused while an account of a replaced merchant is there. The narrow key could not be put back beside it, and without the column
 * nothing would say which of the two takes a new payment.
 */
return new class extends Migration {
    private const TABLE = 'payment_gateway_accounts';

    private const IN_USE = 'in_use';

    /** The key as `2026_11_28_100000` created it, which this widens. */
    private const UNIQUE_BEFORE = 'pga_market_gateway_environment';

    private const UNIQUE_AFTER = 'pga_one_account_in_use';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (!Schema::hasColumn(self::TABLE, self::IN_USE)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->boolean(self::IN_USE)->nullable()->default(true);
            });
        }

        // The wide key goes on first, so there is no moment at which a market could be given two accounts in use.
        if (!Schema::hasIndex(self::TABLE, self::UNIQUE_AFTER)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->unique(['storefront_country', 'gateway', 'environment', self::IN_USE], self::UNIQUE_AFTER);
            });
        }

        if (Schema::hasIndex(self::TABLE, self::UNIQUE_BEFORE)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropUnique(self::UNIQUE_BEFORE);
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::IN_USE)) {
            return;
        }

        if (DB::table(self::TABLE)->whereNull(self::IN_USE)->exists()) {
            throw new RuntimeException(
                'A gateway account of a replaced merchant is kept beside the one in use, for the payments it took. Rolling this migration back would leave two accounts for one market and gateway.',
            );
        }

        if (!Schema::hasIndex(self::TABLE, self::UNIQUE_BEFORE)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->unique(['storefront_country', 'gateway', 'environment'], self::UNIQUE_BEFORE);
            });
        }

        // Before the column: SQLite rebuilds the table on a dropped column and refuses while an index still names it.
        if (Schema::hasIndex(self::TABLE, self::UNIQUE_AFTER)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropUnique(self::UNIQUE_AFTER);
            });
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropColumn(self::IN_USE);
        });
    }
};
