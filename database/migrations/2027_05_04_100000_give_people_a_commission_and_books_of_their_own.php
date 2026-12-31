<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the people of the shop earn by the orders they bring. `profile_commission_rules` holds the agreements, a new version for every change; `profile_commission_lines`
 * what one line of an order came to for one person, with the rule as it was; `profile_commission_movements` everything that ever changed such a line;
 * `profile_ledger_entries` what was approved, taken back and paid, only ever added to; `profile_statements` what one person is to be paid for a time. They stand beside
 * the books of the sellers and touch none of them. No customer, address, telephone, visitor or IP stands in any of them.
 *
 * An order may from now on be shared by two people, so one row for each of them fits in `profile_order_credits`.
 *
 * **Additive.** Five new tables, empty, and one column whose shipped value is what every row means today: nobody earns anything.
 */
return new class extends Migration {
    private const TABLES = ['profile_statements', 'profile_ledger_entries', 'profile_commission_movements', 'profile_commission_lines', 'profile_commission_rules'];

    public function up(): void
    {
        if (!Schema::hasTable('profile_commission_rules')) {
            Schema::create('profile_commission_rules', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('root_id')->default(0);
                $table->unsignedInteger('version')->default(1);
                $table->string('scope', 12);
                $table->unsignedBigInteger('scope_id')->default(0);
                $table->unsignedBigInteger('profile_id')->nullable()->index();
                $table->string('storefront_country', 8)->default('');
                $table->string('kind', 12);
                $table->decimal('percent', 7, 4)->default(0);
                $table->decimal('fixed_amount', 24, 4)->default(0);
                $table->string('currency', 8)->nullable();
                $table->decimal('min_amount', 24, 4)->default(0);
                $table->decimal('max_amount', 24, 4)->default(0);
                $table->string('base', 16);
                $table->json('steps')->nullable();
                $table->dateTime('starts_at')->nullable();
                $table->dateTime('ends_at')->nullable();
                $table->string('note', 300)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->dateTime('approved_at')->nullable();
                $table->dateTime('refused_at')->nullable();
                $table->timestamps();
                $table->index(['approved_at', 'scope', 'scope_id'], 'profile_commission_rules_in_force_index');
                $table->index(['root_id', 'version'], 'profile_commission_rules_versions_index');
            });
        }

        // No key on another table: the rows are written while an order is, and must wait for nobody who changes a page or a product at that moment.
        if (!Schema::hasTable('profile_commission_lines')) {
            Schema::create('profile_commission_lines', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id')->index();
                $table->unsignedBigInteger('order_details_id');
                $table->unsignedBigInteger('profile_id');
                $table->unsignedBigInteger('product_id')->nullable();
                $table->decimal('qty', 14, 3)->default(0);
                $table->json('parts')->nullable();
                $table->unsignedBigInteger('rule_id');
                $table->json('terms');
                $table->decimal('share_percent', 5, 2)->default(100);
                $table->decimal('base_amount', 24, 4)->default(0);
                $table->decimal('amount', 24, 4)->default(0);
                $table->decimal('base_reversed', 24, 4)->default(0);
                $table->decimal('amount_reversed', 24, 4)->default(0);
                $table->decimal('amount_posted', 24, 4)->default(0);
                $table->string('currency', 8);
                $table->unsignedBigInteger('legal_entity_id')->default(0);
                $table->string('storefront_country', 8)->nullable();
                $table->string('paid_by', 12)->default('platform');
                $table->boolean('is_trial')->default(true);
                $table->string('status', 12);
                $table->string('held_for', 20)->nullable();
                $table->string('notice', 20)->nullable();
                $table->dateTime('judged_at');
                $table->dateTime('available_at')->nullable();
                $table->dateTime('approved_at')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->unsignedBigInteger('statement_id')->nullable()->index();
                $table->timestamps();
                $table->unique(['order_details_id', 'profile_id'], 'profile_commission_lines_once_unique');
                $table->index(['profile_id', 'is_trial', 'status'], 'profile_commission_lines_of_somebody_index');
                $table->index(['status', 'is_trial', 'order_id'], 'profile_commission_lines_by_state_index');
            });
        }

        if (!Schema::hasTable('profile_commission_movements')) {
            Schema::create('profile_commission_movements', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('line_id');
                $table->string('kind', 12);
                $table->string('reference_type', 16);
                $table->string('reference_id', 40);
                $table->decimal('base_change', 24, 4)->default(0);
                $table->decimal('amount_change', 24, 4)->default(0);
                $table->string('reason', 300)->nullable();
                $table->unsignedBigInteger('made_by')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->unique(['line_id', 'kind', 'reference_type', 'reference_id'], 'profile_commission_movements_once_unique');
            });
        }

        if (!Schema::hasTable('profile_ledger_entries')) {
            Schema::create('profile_ledger_entries', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('profile_id');
                $table->unsignedBigInteger('legal_entity_id')->default(0);
                $table->string('currency', 8);
                $table->string('type', 16);
                $table->decimal('debit', 24, 4)->default(0);
                $table->decimal('credit', 24, 4)->default(0);
                $table->decimal('balance_after', 24, 4);
                $table->string('reference_type', 16);
                $table->unsignedBigInteger('reference_id');
                $table->string('note', 300)->nullable();
                $table->unsignedBigInteger('made_by')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->unique(['profile_id', 'type', 'reference_type', 'reference_id'], 'profile_ledger_entries_once_unique');
                $table->index(['profile_id', 'legal_entity_id', 'currency', 'id'], 'profile_ledger_entries_chain_index');
            });
        }

        if (!Schema::hasTable('profile_statements')) {
            Schema::create('profile_statements', static function (Blueprint $table): void {
                $table->id();
                $table->string('reference', 32)->unique();
                $table->unsignedBigInteger('profile_id');
                $table->unsignedBigInteger('legal_entity_id')->default(0);
                $table->string('currency', 8);
                $table->unsignedBigInteger('after_entry_id')->default(0);
                $table->unsignedBigInteger('until_entry_id');
                foreach (['opening', 'earned', 'reversed', 'fees', 'to_pay', 'carried'] as $amount) {
                    $table->decimal($amount, 24, 4)->default(0);
                }
                $table->string('status', 12);
                $table->string('open_key', 60)->nullable()->unique();
                $table->unsignedBigInteger('drawn_by')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->dateTime('approved_at')->nullable();
                $table->date('paid_on')->nullable();
                $table->string('paid_note', 300)->nullable();
                $table->unsignedBigInteger('paid_by')->nullable();
                $table->unsignedBigInteger('confirmed_by')->nullable();
                $table->dateTime('confirmed_at')->nullable();
                $table->timestamps();
                $table->index(['profile_id', 'legal_entity_id', 'currency', 'status'], 'profile_statements_of_somebody_index');
            });
        }

        if (Schema::hasTable('profile_order_credits') && !Schema::hasColumn('profile_order_credits', 'share_percent')) {
            Schema::table('profile_order_credits', static function (Blueprint $table): void {
                $table->decimal('share_percent', 5, 2)->default(100);
                $table->unique(['order_id', 'profile_id'], 'profile_order_credits_once_for_each_unique');
            });
            Schema::table('profile_order_credits', static fn (Blueprint $table) => $table->dropUnique(['order_id']));
        }
    }

    /** What somebody earned and was paid stands nowhere else, so a table that holds any is not dropped, and neither is an order that two people share. */
    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("What the people of the shop earned is kept in {$table}. Rolling this migration back would lose it.");
            }
        }

        if (Schema::hasColumn('profile_order_credits', 'share_percent')) {
            if (DB::table('profile_order_credits')->where('share_percent', '<', 100)->exists()) {
                throw new RuntimeException('Some orders are shared by two people. Rolling this migration back would lose one of them.');
            }
            Schema::table('profile_order_credits', static fn (Blueprint $table) => $table->unique('order_id'));
            Schema::table('profile_order_credits', static function (Blueprint $table): void {
                $table->dropUnique('profile_order_credits_once_for_each_unique');
                $table->dropColumn('share_percent');
            });
        }

        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }
};
