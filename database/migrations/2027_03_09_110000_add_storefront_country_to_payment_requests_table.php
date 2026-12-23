<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The storefront a payment was made in, as a column a query can narrow by (M3-02).
 *
 * A payment has recorded its storefront inside `additional_data` since GCC-02, which is text: no report can group by it and no backfill can
 * fill it. The column says the same thing beside it. Additive: it is nullable, has no default and is NOT filled here -- a payment made
 * before it, or made in no storefront, names none until somebody says so with `gcc:storefront:backfill-saudi`. New payments are filled by
 * App\Models\PaymentRequest, which asks the table first, so the platform works before this has run.
 *
 * Its key is made findable as well. This table comes from the installed SQL dump and not from a migration of this project, and the
 * installations differ: OneOrderPerPayment locks a payment by `id` and counts on a key there, while the monitoring page found a table with
 * none. An index is added only where nothing leads with `id` already; a primary key is not, because giving a table one can fail on the rows
 * it holds.
 */
return new class extends Migration
{
    private const TABLE = 'payment_requests';

    private const COLUMN = 'storefront_country';

    private const MARKET_INDEX = 'payment_requests_storefront_country_index';

    private const ID_INDEX = 'payment_requests_id_index';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (!Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $column = $table->char(self::COLUMN, 2)->nullable();

                if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                    $column->charset('ascii')->collation('ascii_bin');
                }
            });
        }

        if (!$this->somethingLeadsWith(self::COLUMN)) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->index(self::COLUMN, self::MARKET_INDEX));
        }

        if (!$this->somethingLeadsWith('id')) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->index('id', self::ID_INDEX));
        }
    }

    /** Dropping the column would forget which market a payment belongs to, so it is refused while any payment names one. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        $holdsTheColumn = Schema::hasColumn(self::TABLE, self::COLUMN);

        if ($holdsTheColumn && DB::table(self::TABLE)->whereNotNull(self::COLUMN)->exists()) {
            throw new RuntimeException('Payments name the market they were made in. Rolling this migration back would forget which.');
        }

        foreach ([self::MARKET_INDEX, self::ID_INDEX] as $index) {
            if (in_array($index, array_column(Schema::getIndexes(self::TABLE), 'name'), true)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropIndex($index));
            }
        }

        if ($holdsTheColumn) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn(self::COLUMN));
        }
    }

    private function somethingLeadsWith(string $column): bool
    {
        return in_array($column, array_map(static fn (array $index): string => (string) ($index['columns'][0] ?? ''), Schema::getIndexes(self::TABLE)), true);
    }
};
