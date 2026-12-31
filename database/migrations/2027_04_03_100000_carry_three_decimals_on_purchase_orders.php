<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The amounts of an order to a supplier hold a third decimal.
 *
 * The dinars and the Omani rial have three: a cost of 1.375 was kept as 1.38, and a hundred of them as 138.00 and not 137.50. The service has always worked in the
 * decimals of the order's own currency; only the columns were narrower.
 *
 * No stored amount changes value: 100.00 becomes 100.000. A cost that was rounded when it was written cannot be known again.
 */
return new class extends Migration
{
    private const AMOUNTS = ['purchase_orders' => ['subtotal', 'total'], 'purchase_order_items' => ['unit_cost', 'line_total']];

    public function up(): void
    {
        $this->keep(digits: 25, decimals: 3);
    }

    /** Refused while an amount has a third decimal, which the older columns would round away. */
    public function down(): void
    {
        foreach (self::AMOUNTS as $table => $columns) {
            foreach (Schema::hasTable($table) ? $columns : [] as $column) {
                if (Schema::hasColumn($table, $column) && DB::table($table)->whereRaw("{$column} <> ROUND({$column}, 2)")->exists()) {
                    throw new RuntimeException('An order to a supplier holds a third decimal. Rolling this migration back would lose it.');
                }
            }
        }

        $this->keep(digits: 24, decimals: 2);
    }

    private function keep(int $digits, int $decimals): void
    {
        foreach (self::AMOUNTS as $table => $columns) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            Schema::table($table, static function (Blueprint $definition) use ($table, $columns, $digits, $decimals): void {
                foreach ($columns as $column) {
                    if (!Schema::hasColumn($table, $column)) {
                        continue;
                    }
                    $definition->decimal($column, $digits, $decimals)->default(0)->change();
                }
            });
        }
    }
};
