<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a marketplace, a payment gateway or a carrier says it owes the shop: who sends statements, each file that was taken, each statement with its signed
 * lines, and each payout that was announced. The money that reached the bank is another table, because it is another fact.
 *
 * No table that stands can hold them: the cost ledger keeps what is a cost and never a sale, a held amount or a balance, and the statements of the gateways are
 * compared with orders and not kept line by line.
 */
return new class extends Migration {
    private const TABLES = ['channel_payout_parts', 'channel_payouts', 'channel_statement_lines', 'channel_statements', 'channel_statement_files', 'channel_statement_sources'];

    public function up(): void
    {
        if (!Schema::hasTable('channel_statement_sources')) {
            Schema::create('channel_statement_sources', static function (Blueprint $table): void {
                $table->id();
                $table->string('kind', 16);
                $table->string('provider', 64);
                $table->string('name', 160);
                $table->unsignedBigInteger('account_id')->nullable()->index();
                $table->unsignedBigInteger('legal_entity_id')->nullable()->index();
                $table->string('storefront_country', 8)->default('')->index();
                $table->string('currency', 8);
                $table->unsignedBigInteger('bank_account_id')->nullable()->index();
                $table->string('template', 40);
                $table->text('names_of_columns')->nullable();
                // What a person said a label of this source means, by the label.
                $table->text('decided_kinds')->nullable();
                // `minus` or `plus`: how this source writes what it takes. Empty while its files say it themselves.
                $table->string('costs_are_written', 8)->nullable();
                $table->unsignedSmallInteger('days_to_arrive')->nullable();
                $table->boolean('is_active')->default(true);
                $table->string('identity', 64)->unique('channel_sources_identity');
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('channel_statement_files')) {
            Schema::create('channel_statement_files', static function (Blueprint $table): void {
                $table->id();
                // `statement` or `bank`.
                $table->string('what', 16);
                $table->unsignedBigInteger('source_id')->nullable()->index();
                $table->unsignedBigInteger('bank_account_id')->nullable()->index();
                $table->string('name', 191);
                $table->string('sha256', 64)->index();
                // The lines themselves: the same file under another name, or saved again as another kind of file, has the same one.
                $table->string('content_key', 64)->index();
                $table->string('in_force', 64)->nullable()->unique('channel_files_in_force');
                $table->text('names_of_columns')->nullable();
                $table->unsignedInteger('lines_taken')->default(0);
                $table->unsignedInteger('lines_known')->default(0);
                $table->date('period_from')->nullable();
                $table->date('period_until')->nullable();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->timestamp('taken_back_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('channel_statements')) {
            Schema::create('channel_statements', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('source_id');
                $table->unsignedBigInteger('file_id')->nullable()->index();
                // `file` or `api`.
                $table->string('came_by', 8);
                $table->string('number', 120);
                // Whether the channel numbers it, or the person who brought the file did.
                $table->boolean('is_numbered_there')->default(false);
                $table->string('in_force', 64)->nullable()->unique('channel_statements_in_force');
                $table->string('currency', 8);
                $table->date('period_from')->nullable();
                $table->date('period_until')->nullable();
                // Empty where the paper does not say it. It is never written as nought.
                $table->decimal('opening_stated', 20, 6)->nullable();
                $table->decimal('payable_stated', 20, 6)->nullable();
                $table->decimal('closing_stated', 20, 6)->nullable();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('taken_back_at')->nullable();
                $table->timestamps();
                $table->index(['source_id', 'period_until'], 'channel_statements_source');
            });
        }

        if (!Schema::hasTable('channel_statement_lines')) {
            Schema::create('channel_statement_lines', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('statement_id');
                $table->unsignedBigInteger('source_id');
                $table->unsignedInteger('line')->default(0);
                // Empty while nobody knows what it is: it is set aside and never put under a general heading.
                $table->string('kind', 32)->nullable();
                // For a tax: the kind it is the tax of.
                $table->string('tax_of', 32)->nullable();
                $table->string('label', 191);
                $table->string('order_reference', 191)->nullable();
                $table->string('package_reference', 191)->nullable();
                $table->string('item_reference', 191)->nullable();
                $table->string('sku', 191)->nullable();
                // `channel` or `seller`: whose warehouse sent it, and who pays for a discount. Empty where the paper does not say.
                $table->string('fulfilled_by', 16)->nullable();
                $table->string('funded_by', 16)->nullable();
                $table->string('currency', 8);
                // Signed as the shop sees it: what it gets is above nought, what is taken from it below.
                $table->decimal('amount', 20, 6);
                $table->decimal('tax_inside', 20, 6)->nullable();
                // What the customer paid in another currency and the rate of the payer, where the paper says so. Nothing is worked out from them.
                $table->string('original_currency', 8)->nullable();
                $table->decimal('original_amount', 20, 6)->nullable();
                $table->decimal('provider_rate', 20, 10)->nullable();
                $table->date('happened_on')->nullable();
                $table->string('in_force', 64)->nullable()->unique('channel_lines_in_force');
                // The line without the number of its statement, which is how a period that overlaps another is seen.
                $table->string('alike_key', 64);
                $table->boolean('may_repeat')->default(false);
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();
                $table->index(['statement_id', 'kind'], 'channel_lines_statement');
                $table->index(['source_id', 'alike_key'], 'channel_lines_alike');
                $table->index(['source_id', 'order_reference'], 'channel_lines_order');
            });
        }

        if (!Schema::hasTable('channel_payouts')) {
            Schema::create('channel_payouts', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('source_id');
                $table->string('reference', 191);
                $table->string('in_force', 64)->nullable()->unique('channel_payouts_in_force');
                $table->string('currency', 8);
                $table->decimal('amount', 20, 6);
                $table->date('announced_on')->nullable();
                $table->date('expected_on')->nullable();
                // `announced`, `failed` or `cancelled`: what the payer says. Whether it arrived is the bank's to say.
                $table->string('state', 16)->default('announced');
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->timestamp('taken_back_at')->nullable();
                $table->timestamps();
                $table->index(['source_id', 'announced_on'], 'channel_payouts_source');
            });
        }

        if (!Schema::hasTable('channel_payout_parts')) {
            Schema::create('channel_payout_parts', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('payout_id');
                $table->unsignedBigInteger('statement_id')->index();
                $table->decimal('amount', 20, 6);
                $table->timestamps();
                $table->unique(['payout_id', 'statement_id'], 'channel_payout_parts_once');
            });
        }
    }

    /** What a channel said is known nowhere else here, so a table that holds any is not dropped. */
    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("The table {$table} holds what is written nowhere else. Rolling this migration back would forget it.");
            }
        }
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }
};
