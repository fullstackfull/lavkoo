<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The rest of the rows that hold an order's money say what it is counted in (d:144): the expenses its settlement books, its tax by rate, each
 * line's share of its coupon, and what an edit of it left to pay or to give back.
 *
 * The same pair, with the same meaning, as `2026_11_27_100000_add_order_currency_to_order_money_rows` gave the lines, the payment transactions
 * and the two refund tables: `currency_code` is the currency the stored amount IS in and `currency_rate` is the rate that turns it into that
 * currency, both copied from the order's own record. A row whose order records none keeps both empty and is read as it was before.
 *
 * A row of `order_details_rewards` that holds loyalty points holds no money: its two columns stay empty whatever its order was sold in.
 *
 * They are found by their order, once for each order that names a currency and inside the transaction that places it. Two of the four tables came
 * without an index on `order_id`, so each search would read the whole table: a table no index of which begins with that column is given one.
 *
 * Additive: every column is nullable, carries no default, and nothing is backfilled here. `orders:backfill-currency` gives the rows written
 * before it what their orders record. The columns are appended and the index is built beside the rows, so on MySQL and MariaDB
 * no table is rebuilt or locked while orders are placed.
 */
return new class extends Migration {
    private const TABLES = ['transactions', 'order_taxes', 'order_details_rewards', 'order_edit_histories'];

    private const CURRENCY = 'currency_code';

    private const RATE = 'currency_rate';

    private const ORDER = 'order_id';

    /** Ends the name of an index of ours, so that a rollback takes back no index that was there before. */
    private const INDEX = '_money_rows_of_an_order_index';

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $missing = array_values(array_filter([self::CURRENCY, self::RATE], static fn (string $column): bool => !Schema::hasColumn($table, $column)));
            $isSearchedWhole = !$this->isIndexedByOrder(table: $table);

            if ($missing !== [] || $isSearchedWhole) {
                $this->append(table: $table, columns: $missing, withIndex: $isSearchedWhole);
            }
        }
    }

    /**
     * Dropping the columns would forget what an expense or a tax was counted in, which cannot be worked out again from the amount, so it is
     * refused while any row carries a currency.
     */
    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, self::CURRENCY) && DB::table($table)->whereNotNull(self::CURRENCY)->exists()) {
                throw new RuntimeException('Rows of ' . $table . ' carry a currency. Rolling this migration back would forget what they were counted in.');
            }
        }

        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasIndex($table, $table . self::INDEX)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($table . self::INDEX));
            }

            $present = Schema::hasTable($table)
                ? array_values(array_filter([self::CURRENCY, self::RATE], static fn (string $column): bool => Schema::hasColumn($table, $column)))
                : [];

            if ($present !== []) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($present));
            }
        }
    }

    /**
     * In one statement, which on MySQL and MariaDB names ALGORITHM=INPLACE, LOCK=NONE: an engine that will not take those clauses for this
     * change fails the migration instead of quietly locking tables a checkout writes to.
     *
     * @param list<string> $columns
     */
    private function append(string $table, array $columns, bool $withIndex): void
    {
        if (!in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table($table, function (Blueprint $blueprint) use ($table, $columns, $withIndex): void {
                foreach ($columns as $column) {
                    $column === self::CURRENCY
                        ? $blueprint->string(self::CURRENCY, 8)->nullable()
                        : $blueprint->decimal(self::RATE, 20, 8)->nullable();
                }
                if ($withIndex) {
                    $blueprint->index(self::ORDER, $table . self::INDEX);
                }
            });

            return;
        }

        $additions = array_map(
            static fn (string $column): string => 'ADD COLUMN `' . $column . '` ' . ($column === self::CURRENCY ? 'VARCHAR(8) NULL' : 'DECIMAL(20,8) NULL'),
            $columns,
        );
        if ($withIndex) {
            $additions[] = 'ADD INDEX `' . $table . self::INDEX . '` (`' . self::ORDER . '`)';
        }

        DB::statement('ALTER TABLE `' . $table . '` ' . implode(', ', $additions) . ', ALGORITHM=INPLACE, LOCK=NONE');
    }

    /** Whether the rows of one order are found without reading the others: an index serves the search only when the order is its first column. */
    private function isIndexedByOrder(string $table): bool
    {
        return collect(Schema::getIndexes($table))->contains(static fn (array $index): bool => ($index['columns'][0] ?? null) === self::ORDER);
    }
};
