<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The sheets in which a courier says what it took at the doors and what it keeps for itself, each line with the order it is about.
 * No table held it: an order knows what its customer paid and not what the courier handed over, and the cash of the shop's own riders is one
 * sum for each rider, which cannot say which orders a payment was for or that the same sheet was already counted.
 */
return new class extends Migration {
    private const TABLES = ['courier_cash_lines', 'courier_cash_statements'];

    public function up(): void
    {
        if (!Schema::hasTable('courier_cash_statements')) {
            Schema::create('courier_cash_statements', static function (Blueprint $table): void {
                $table->id();
                $table->string('courier', 140);
                $table->string('number', 100);
                $table->string('currency', 8);
                $table->date('paid_on')->nullable();
                $table->decimal('paid_out', 20, 6)->nullable();
                $table->text('names_of_columns')->nullable();
                $table->string('note', 500)->nullable();
                // The same sheet counts once; it is empty again when the sheet was taken back.
                $table->string('sheet_in_force', 64)->nullable()->unique();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->timestamp('taken_back_at')->nullable();
                $table->timestamps();
                $table->index(['courier', 'id']);
            });
        }

        if (!Schema::hasTable('courier_cash_lines')) {
            Schema::create('courier_cash_lines', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('courier_cash_statement_id')->nullable()->index();
                $table->unsignedInteger('line')->default(0);
                $table->string('courier', 140);
                $table->string('reference', 191);
                $table->unsignedBigInteger('order_id')->nullable();
                $table->string('currency', 8);
                $table->decimal('collected', 20, 6);
                $table->decimal('fee', 20, 6)->default(0);
                $table->string('note', 500)->nullable();
                $table->boolean('is_settled')->default(false);
                $table->boolean('is_in_force')->default(true);
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->timestamps();
                $table->index(['order_id', 'courier', 'is_in_force'], 'courier_cash_lines_order');
            });
        }
    }

    /** What a courier said it paid is known nowhere else, so a table that holds any is not dropped. */
    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("The table {$table} holds what is written nowhere else. Rolling this migration back would forget it.");
            }

            Schema::dropIfExists($table);
        }
    }
};
