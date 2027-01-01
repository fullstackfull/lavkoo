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
    public function up(): void
    {
        if (Schema::hasTable('payment_settlement_tariffs') && !Schema::hasColumn('payment_settlement_tariffs', 'programme')) {
            Schema::table('payment_settlement_tariffs', static function (Blueprint $table): void {
                $table->string('programme', 64)->nullable();
            });
        }
        if (Schema::hasTable('payment_settlement_items') && !Schema::hasColumn('payment_settlement_items', 'programme')) {
            Schema::table('payment_settlement_items', static function (Blueprint $table): void {
                $table->string('programme', 64)->nullable();
            });
        }
        if (Schema::hasTable('payment_settlement_items') && !Schema::hasColumn('payment_settlement_items', 'expected_share')) {
            Schema::table('payment_settlement_items', static function (Blueprint $table): void {
                $table->decimal('expected_share', 24, 6)->nullable();
            });
        }
    }

    public function down(): void
    {
        $this->forget('payment_settlement_tariffs', 'programme');
        $this->forget('payment_settlement_items', 'programme');
        $this->forget('payment_settlement_items', 'expected_share');
    }

    private function forget(string $from, string $column): void
    {
        if (!Schema::hasTable($from) || !Schema::hasColumn($from, $column)) {
            return;
        }
        if (DB::table($from)->whereNotNull($column)->exists()) {
            throw new RuntimeException("{$from}.{$column} holds what is written nowhere else. Rolling this migration back would forget it.");
        }
        Schema::table($from, static fn (Blueprint $table) => $table->dropColumn($column));
    }
};
