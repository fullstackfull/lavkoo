<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What is written down once about the expenses to come: contracts that come back, who has to approve what, and how much may be spent.
 *
 * No table that stands holds any of it. The contracts of `operational_cost_contracts` are price lists of couriers and warehouses, which give a cost for each order and never a bill for
 * each month; the approvals of the panel know a kind of request and not an amount, a currency or a category; and nothing in the shop is a plan of what may be spent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('shop_expense_contracts')) {
            Schema::create('shop_expense_contracts', static function (Blueprint $table): void {
                $table->id();
                $table->string('name', 160);
                $table->string('country', 8);
                $table->string('nature', 20)->default('running');
                $table->string('category', 40);
                $table->unsignedBigInteger('supplier_id')->nullable();
                $table->string('party_name', 191);
                $table->string('currency', 8);
                $table->decimal('net', 20, 6);
                $table->decimal('tax_recoverable', 20, 6)->default(0);
                $table->decimal('tax_not_recoverable', 20, 6)->default(0);
                $table->string('every', 10)->default('month');
                $table->date('starts_on');
                $table->date('ends_on')->nullable();
                $table->unsignedSmallInteger('days_to_pay')->default(0);
                $table->text('shares')->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['is_active', 'starts_on'], 'shop_expense_contracts_running_idx');
            });
        }

        if (!Schema::hasTable('shop_expense_rules')) {
            Schema::create('shop_expense_rules', static function (Blueprint $table): void {
                $table->id();
                $table->string('country', 8)->nullable();
                $table->string('category', 40)->nullable();
                $table->string('currency', 8)->nullable();
                $table->decimal('from_amount', 20, 6)->default(0);
                $table->unsignedBigInteger('role_id')->nullable();
                $table->unsignedTinyInteger('approvers')->default(1);
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['is_active', 'country'], 'shop_expense_rules_active_idx');
            });
        }

        if (!Schema::hasTable('shop_expense_budgets')) {
            Schema::create('shop_expense_budgets', static function (Blueprint $table): void {
                $table->id();
                $table->string('country', 8);
                $table->string('category', 40);
                $table->string('period', 7);
                $table->string('currency', 8);
                $table->decimal('amount', 20, 6);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->unique(['country', 'category', 'period'], 'shop_expense_budgets_once_unique');
            });
        }
    }

    public function down(): void
    {
        foreach (['shop_expense_budgets', 'shop_expense_rules', 'shop_expense_contracts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
