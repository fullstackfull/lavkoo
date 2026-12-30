<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an account has had written is counted for its kind (a seller, a customer, an employee, or the shop as a whole) and for one month. A line without a
 * kind is the count of before: it stays as it is and limits nobody.
 */
return new class extends Migration {
    private const ONE_LINE = 'ai_setting_logs_one_line_a_month';

    public function up(): void
    {
        if (!Schema::hasTable('ai_setting_logs')) {
            return;
        }

        foreach (['actor_type' => 20, 'month' => 7] as $column => $length) {
            if (!Schema::hasColumn('ai_setting_logs', $column)) {
                Schema::table('ai_setting_logs', static fn (Blueprint $table) => $table->string($column, $length)->nullable());
            }
        }

        if (!Schema::hasIndex('ai_setting_logs', self::ONE_LINE)) {
            Schema::table('ai_setting_logs', static fn (Blueprint $table) => $table->unique(['actor_type', 'seller_id', 'month'], self::ONE_LINE));
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('ai_setting_logs')) {
            return;
        }

        if (Schema::hasIndex('ai_setting_logs', self::ONE_LINE)) {
            Schema::table('ai_setting_logs', static fn (Blueprint $table) => $table->dropUnique(self::ONE_LINE));
        }

        foreach (['actor_type', 'month'] as $column) {
            if (Schema::hasColumn('ai_setting_logs', $column)) {
                Schema::table('ai_setting_logs', static fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
