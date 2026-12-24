<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A support issue belongs to the market it was raised in, and may be assigned to a named employee (GCC-20 level 2, L2-1).
 *
 * TWO gaps, and the first is what makes the second safe. `support_tickets` said which customer raised an issue and said nothing about WHERE: with six
 * markets the same table holds every market's issues, so an operator of Kuwait asking for "the issues" was asking for Riyadh's as well. And it had no
 * assignee at all -- an issue was answered by whoever happened to read it, and the platform kept no record of who had taken it.
 *
 * The owner authorised the daily-operations class of the Super Admin API on 2026-12-20, and assigning an issue within one market is its first action.
 * An action isolated by market needs the market to be a recorded fact rather than a guess, which is this migration.
 *
 * Additive, and nothing that exists is touched. All four columns are nullable with no backfill:
 *
 *  - `storefront_country` follows the rule every market-bearing table of this platform follows ({@see \App\Services\Storefront\StorefrontMarketRows}):
 *    a row with NO market is the DEFAULT storefront's, because every issue raised before this one was raised in the only storefront there has ever
 *    been. That is a fact and not a guess -- unlike the market of an order whose lines span two, which is counted apart and never as Saudi.
 *  - `assigned_admin_id`, `assigned_at` and `assigned_by` are empty for every issue, which is the honest record: nothing was assigned, because
 *    nothing could be.
 *
 * The market is indexed, because every read of this table by an operator narrows on it. The assignee is indexed, because the question an employee asks
 * is "what is mine". On MySQL and MariaDB the market is compared byte for byte (ascii_bin), as every other market column of this platform is.
 */
return new class extends Migration {
    private const TABLE = 'support_tickets';

    private const MARKET = 'storefront_country';

    private const MARKET_INDEX = 'support_tickets_storefront_country_index';

    private const ASSIGNEE = 'assigned_admin_id';

    private const ASSIGNEE_INDEX = 'support_tickets_assigned_admin_id_index';

    private const ASSIGNED_AT = 'assigned_at';

    private const ASSIGNED_BY = 'assigned_by';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            if (!Schema::hasColumn(self::TABLE, self::MARKET)) {
                $column = $table->char(self::MARKET, 2)->nullable();

                if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                    $column->charset('ascii')->collation('ascii_bin');
                }

                $table->index(self::MARKET, self::MARKET_INDEX);
            }

            if (!Schema::hasColumn(self::TABLE, self::ASSIGNEE)) {
                $table->unsignedBigInteger(self::ASSIGNEE)->nullable();
                $table->index(self::ASSIGNEE, self::ASSIGNEE_INDEX);
            }

            if (!Schema::hasColumn(self::TABLE, self::ASSIGNED_AT)) {
                $table->timestamp(self::ASSIGNED_AT)->nullable();
            }

            if (!Schema::hasColumn(self::TABLE, self::ASSIGNED_BY)) {
                $table->unsignedBigInteger(self::ASSIGNED_BY)->nullable();
            }
        });
    }

    /**
     * Refused while any row names a market or an assignee. Dropping the market would turn another market's issue into the default storefront's, and an
     * operator of Riyadh would be served Kuwait's customers; dropping the assignee would forget who had taken an issue, which is the half of the record
     * a customer's answer depends on. A host that wants the columns gone empties them deliberately first.
     */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        foreach ([self::MARKET => 'market', self::ASSIGNEE => 'assignee'] as $column => $what) {
            if (Schema::hasColumn(self::TABLE, $column) && DB::table(self::TABLE)->whereNotNull($column)->exists()) {
                throw new RuntimeException("Support issues name a {$what}. Rolling this migration back would forget which.");
            }
        }

        $indexes = collect(Schema::getIndexes(self::TABLE))->pluck('name')->all();

        Schema::table(self::TABLE, function (Blueprint $table) use ($indexes): void {
            foreach ([self::MARKET_INDEX, self::ASSIGNEE_INDEX] as $index) {
                if (in_array($index, $indexes, true)) {
                    $table->dropIndex($index);
                }
            }

            foreach ([self::MARKET, self::ASSIGNEE, self::ASSIGNED_AT, self::ASSIGNED_BY] as $column) {
                if (Schema::hasColumn(self::TABLE, $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
