<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What it costs to run a shop: each expense once, with its lines, who bears it, its papers, what was paid of it, and everything that was decided about it.
 *
 * Five states stand side by side because none of them says another: approved is not sent, sent is not posted, posted is not paid, and paid is not matched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('shop_expenses')) {
            Schema::create('shop_expenses', static function (Blueprint $table): void {
                $table->id();
                // The market is the company too: a company is written for its country, one for each.
                $table->string('country', 8);
                $table->string('branch', 120)->nullable();
                $table->string('channel', 60)->nullable();
                $table->string('department', 120)->nullable();

                $table->string('nature', 20)->default('running');
                $table->string('category', 40);
                $table->string('paid_by', 12)->default('company');
                $table->unsignedBigInteger('supplier_id')->nullable();
                $table->unsignedBigInteger('employee_id')->nullable();
                $table->string('party_name', 191);

                $table->string('document_type', 20)->default('bill');
                $table->string('document_number', 120)->nullable();
                $table->char('document_key', 64)->nullable();
                $table->date('issued_on');
                $table->date('served_on')->nullable();
                $table->date('due_on')->nullable();
                $table->date('period_start')->nullable();
                $table->date('period_end')->nullable();
                $table->string('description', 500)->nullable();

                $table->string('currency', 8);
                $table->decimal('net', 20, 6);
                $table->decimal('discount', 20, 6)->default(0);
                $table->decimal('tax_recoverable', 20, 6)->default(0);
                $table->decimal('tax_not_recoverable', 20, 6)->default(0);
                $table->decimal('total', 20, 6);
                $table->decimal('open_amount', 20, 6);
                $table->string('company_currency', 8);
                $table->decimal('rate', 20, 10)->nullable();
                $table->string('rate_source', 60)->nullable();
                $table->date('rate_on')->nullable();
                $table->decimal('company_total', 20, 6)->nullable();
                $table->decimal('company_cost', 20, 6)->nullable();

                $table->string('payment_source', 60)->nullable();
                $table->string('journal', 60)->nullable();
                $table->string('account', 60)->nullable();
                $table->string('cost_centre', 80)->nullable();
                $table->string('project', 80)->nullable();
                $table->string('campaign', 120)->nullable();
                $table->unsignedBigInteger('order_id')->nullable();
                $table->string('shipment_reference', 120)->nullable();
                $table->string('settlement_reference', 120)->nullable();
                $table->unsignedBigInteger('cost_invoice_id')->nullable();

                $table->string('source', 12)->default('hand');
                $table->string('source_key', 191)->nullable()->unique('shop_expenses_source_unique');
                $table->unsignedBigInteger('contract_id')->nullable();
                $table->string('contract_period', 20)->nullable();

                $table->string('state', 16)->default('draft');
                $table->string('sending_state', 16)->default('not_sent');
                $table->string('posting_state', 16)->default('not_posted');
                $table->string('payment_state', 16)->default('unpaid');
                $table->string('matching_state', 16)->default('not_matched');
                $table->string('sending_reason', 60)->nullable();
                // What the books said the last time they were read. They stand beside the figures of the shop, so that a difference is seen and not written over.
                $table->decimal('odoo_total', 20, 6)->nullable();
                $table->decimal('odoo_open_amount', 20, 6)->nullable();
                $table->timestamp('odoo_read_at')->nullable();

                $table->unsignedInteger('version')->default(1);
                $table->char('approved_seal', 64)->nullable();
                $table->unsignedBigInteger('submitted_by')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('approved_at')->nullable();

                $table->string('likeness', 16)->default('none');
                $table->string('likeness_reason', 40)->nullable();
                $table->unsignedBigInteger('like_expense_id')->nullable();
                $table->unsignedBigInteger('evidence_of_id')->nullable();

                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('note', 1000)->nullable();
                $table->timestamps();

                $table->unique(['contract_id', 'contract_period'], 'shop_expenses_contract_period_unique');
                $table->index(['country', 'state', 'issued_on'], 'shop_expenses_list_idx');
                $table->index(['document_key'], 'shop_expenses_document_idx');
                $table->index(['payment_state', 'due_on'], 'shop_expenses_due_idx');
                $table->index(['country', 'currency', 'total'], 'shop_expenses_amount_idx');
                $table->index(['evidence_of_id'], 'shop_expenses_evidence_idx');
                $table->index(['created_by'], 'shop_expenses_maker_idx');
            });
        }

        if (!Schema::hasTable('shop_expense_lines')) {
            Schema::create('shop_expense_lines', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('expense_id');
                $table->string('description', 500);
                $table->decimal('quantity', 20, 6)->default(1);
                $table->decimal('unit_price', 20, 6);
                $table->decimal('net', 20, 6);
                $table->timestamps();
                $table->index('expense_id', 'shop_expense_lines_expense_idx');
            });
        }

        if (!Schema::hasTable('shop_expense_shares')) {
            Schema::create('shop_expense_shares', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('expense_id');
                $table->string('kind', 16);
                $table->string('country', 8);
                $table->string('target', 120)->nullable();
                $table->decimal('percent', 12, 6)->nullable();
                // Of the whole paper, and of what of it is a cost: the tax that is given back is nobody's cost.
                $table->decimal('amount', 20, 6);
                $table->decimal('cost', 20, 6);
                $table->boolean('is_between_companies')->default(false);
                $table->string('paper_number', 120)->nullable();
                $table->date('paper_on')->nullable();
                $table->unsignedBigInteger('paper_by')->nullable();
                // What the other company takes over, in its own currency, as the paper says.
                $table->decimal('received_cost', 20, 6)->nullable();
                $table->timestamps();
                $table->index('expense_id', 'shop_expense_shares_expense_idx');
                $table->index(['country', 'kind'], 'shop_expense_shares_country_idx');
            });
        }

        if (!Schema::hasTable('shop_expense_papers')) {
            Schema::create('shop_expense_papers', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('expense_id');
                $table->string('kind', 16)->default('bill');
                $table->string('path', 191);
                $table->string('name', 191);
                $table->string('mime', 100);
                $table->unsignedBigInteger('size');
                $table->char('fingerprint', 64);
                $table->unsignedBigInteger('added_by')->nullable();
                $table->timestamps();
                $table->unique(['expense_id', 'fingerprint'], 'shop_expense_papers_once_unique');
                $table->index('fingerprint', 'shop_expense_papers_fingerprint_idx');
            });
        }

        if (!Schema::hasTable('shop_expense_payments')) {
            Schema::create('shop_expense_payments', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('expense_id');
                $table->char('once', 64)->unique('shop_expense_payments_once_unique');
                $table->string('kind', 16);
                $table->decimal('amount', 20, 6);
                $table->string('currency', 8);
                $table->date('paid_on');
                $table->string('method', 60)->nullable();
                $table->string('reference', 120);
                $table->string('source', 12)->default('hand');
                $table->unsignedBigInteger('recorded_by')->nullable();
                $table->timestamps();
                $table->index('expense_id', 'shop_expense_payments_expense_idx');
            });
        }

        if (!Schema::hasTable('shop_expense_decisions')) {
            Schema::create('shop_expense_decisions', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('expense_id');
                $table->unsignedInteger('version');
                $table->char('seal', 64);
                $table->unsignedBigInteger('admin_id');
                $table->unsignedBigInteger('role_id')->nullable();
                $table->string('decision', 16);
                $table->string('reason', 500)->nullable();
                $table->timestamps();
                $table->unique(['expense_id', 'version', 'admin_id'], 'shop_expense_decisions_once_unique');
            });
        }

        if (!Schema::hasTable('shop_expense_moments')) {
            Schema::create('shop_expense_moments', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('expense_id');
                $table->string('what', 40);
                $table->string('by_whom', 12);
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->text('facts')->nullable();
                $table->timestamps();
                $table->index('expense_id', 'shop_expense_moments_expense_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['shop_expense_moments', 'shop_expense_decisions', 'shop_expense_payments', 'shop_expense_papers', 'shop_expense_shares', 'shop_expense_lines', 'shop_expenses'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
