<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which bank, lending company or network of outlets a payment went through, beside the way it was paid (docs/payments/egypt.md), so that a charge can hold
 * for one of them alone. `expected_share` is the part of `expected_fee` the shop carries of a customer's instalments; what the credit costs the customer is
 * the customer's own and is written nowhere here.
 */
return new class extends Migration {
    private const COLUMNS = ['payment_settlement_tariffs' => ['programme'], 'payment_settlement_items' => ['programme', 'expected_share']];

    public function up(): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasTable($name) && !Schema::hasColumn($name, $column)) {
                    Schema::table($name, static fn (Blueprint $table) => $column === 'programme' ? $table->string($column, 40)->nullable() : $table->decimal($column, 24, 6)->nullable());
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            foreach ($columns as $column) {
                if (!Schema::hasTable($name) || !Schema::hasColumn($name, $column)) {
                    continue;
                }
                if (DB::table($name)->whereNotNull($column)->exists()) {
                    throw new RuntimeException("{$name}.{$column} holds what is written nowhere else. Rolling this migration back would forget it.");
                }
                Schema::table($name, static fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
