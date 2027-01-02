<?php

use App\Services\Database\FinishedTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a payment gateway owes for each payment, and what became of it (docs/payments/settlements.md).
 *
 * `payment_settlement_profiles`: where the money of a merchant account is booked and when it is due, from a day. A row that was approved is never changed:
 * a payment points at it for good. A narrower row (a market, a currency, a company) goes before the general one.
 *
 * `payment_settlement_tariffs`: what the provider charges under one profile. `is_given_back` empty says that nobody knows whether a fee comes back.
 *
 * `payment_settlement_items`: one row for one collection, one refund or one dispute, with the four currencies apart and the estimate of that day.
 *
 * `payment_settlement_ties`: which line of a statement speaks of which payment. The statement itself, its lines, the transfers and the bank stand in the
 * tables of the general import and are only pointed at (`line_key`, `transfer_key`).
 *
 * `payment_settlement_shares`: how much of one transfer was for one payment. `payment_settlement_differences`: what does not agree, who explained it and who
 * agreed to the explanation. All of them ship empty.
 */
return new class extends Migration {
    private const TABLES = [
        'payment_settlement_differences', 'payment_settlement_shares', 'payment_settlement_ties', 'payment_settlement_items', 'payment_settlement_tariffs',
        'payment_settlement_profiles',
    ];

    public function up(): void
    {
        if (!FinishedTable::stands('payment_settlement_profiles', lastKey: 'psp_source')) {
            Schema::create('payment_settlement_profiles', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('merchant_account_id');
                $table->string('name', 160);
                $table->string('market', 8)->nullable();
                $table->string('currency', 8)->nullable();
                $table->unsignedBigInteger('company_id')->nullable();
                $table->string('channel', 16)->nullable();
                $table->date('starts_on');
                $table->date('ends_on')->nullable();
                $table->string('state', 16)->default('draft');
                $table->string('settled_currency', 8);
                $table->string('books_currency', 8)->nullable();
                $table->text('books')->nullable();
                $table->string('branch', 120)->nullable();
                $table->string('cost_centre', 120)->nullable();
                $table->string('cycle', 24)->default('daily');
                $table->unsignedTinyInteger('cycle_day')->nullable();
                $table->string('cut_off', 5)->default('00:00');
                $table->string('time_zone', 64);
                $table->unsignedSmallInteger('days_to_arrive')->nullable();
                $table->unsignedSmallInteger('days_of_grace')->default(2);
                $table->text('tolerances')->nullable();
                $table->unsignedBigInteger('statement_source_id')->nullable()->index('psp_source');
                $table->unsignedBigInteger('responsible_id')->nullable();
                $table->date('closed_until')->nullable();
                $table->string('old_payments', 24)->default('left_alone');
                $table->string('contract_reference', 191)->nullable();
                $table->unsignedBigInteger('proposed_by')->nullable();
                $table->timestamp('proposed_at')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
                $table->index(['merchant_account_id', 'state', 'starts_on'], 'psp_account_state_day');
            });
        }

        if (!FinishedTable::stands('payment_settlement_tariffs', lastKey: 'pst_profile')) {
            Schema::create('payment_settlement_tariffs', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('profile_id')->index('pst_profile');
                $table->string('charged_for', 24);
                $table->string('way', 32)->nullable();
                $table->string('origin', 16)->nullable();
                $table->string('method', 24);
                $table->decimal('percent', 24, 6)->nullable();
                $table->decimal('fixed', 24, 6)->nullable();
                $table->text('steps')->nullable();
                $table->decimal('least', 24, 6)->nullable();
                $table->decimal('most', 24, 6)->nullable();
                $table->string('currency', 8);
                $table->decimal('tax_percent', 24, 6)->nullable();
                $table->boolean('is_given_back')->nullable();
                $table->timestamps();
            });
        }

        if (!FinishedTable::stands('payment_settlement_items', lastKey: 'psi_profile')) {
            Schema::create('payment_settlement_items', static function (Blueprint $table): void {
                $table->id();
                $table->string('kind', 16);
                // The same event is written once, however often and by however many at a time it is told.
                $table->string('event_key', 191)->unique('psi_event');
                $table->unsignedBigInteger('parent_id')->nullable()->index('psi_parent');
                $table->string('attempt_key', 64)->index('psi_attempt');
                $table->string('payment_key', 64)->index('psi_payment');
                $table->string('order_group_id', 191)->nullable();
                $table->unsignedBigInteger('order_id')->nullable()->index('psi_order');
                $table->unsignedBigInteger('merchant_account_id')->nullable();
                $table->unsignedBigInteger('profile_id')->nullable()->index('psi_profile');
                $table->string('gateway', 64);
                $table->string('environment', 8);
                $table->string('market', 8);
                $table->unsignedBigInteger('company_id')->nullable();
                $table->string('channel', 16);
                $table->string('way', 32)->nullable();
                $table->string('origin', 16)->nullable();
                $table->string('provider_reference', 191)->nullable();
                $table->string('order_currency', 8)->nullable();
                $table->decimal('order_amount', 24, 6)->nullable();
                $table->string('paid_currency', 8);
                $table->decimal('paid_amount', 24, 6);
                $table->string('settled_currency', 8)->nullable();
                $table->decimal('settled_amount', 24, 6)->nullable();
                $table->decimal('rate', 24, 10)->nullable();
                $table->string('rate_from', 24)->nullable();
                $table->date('rate_day')->nullable();
                $table->string('books_currency', 8)->nullable();
                $table->decimal('books_amount', 24, 6)->nullable();
                $table->decimal('books_rate', 24, 10)->nullable();
                $table->decimal('expected_fee', 24, 6)->nullable();
                $table->decimal('expected_fee_tax', 24, 6)->nullable();
                $table->decimal('expected_net', 24, 6)->nullable();
                $table->text('worked_out_by')->nullable();
                $table->date('happened_on');
                $table->date('expected_on')->nullable();
                $table->timestamps();
                $table->index(['merchant_account_id', 'provider_reference'], 'psi_account_reference');
                $table->index(['merchant_account_id', 'happened_on'], 'psi_account_day');
                $table->index(['market', 'happened_on'], 'psi_market_day');
            });
        }

        if (!FinishedTable::stands('payment_settlement_ties', lastKey: 'pstie_statement')) {
            Schema::create('payment_settlement_ties', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('item_id')->index('pstie_item');
                $table->string('line_key', 100);
                // Empty again when the statement was taken back, so that the corrected one can be tied.
                $table->string('in_force', 100)->nullable()->unique('pstie_in_force');
                $table->string('statement_key', 100)->index('pstie_statement');
                $table->string('kind', 24);
                $table->string('currency', 8);
                $table->decimal('amount', 24, 6);
                $table->string('original_currency', 8)->nullable();
                $table->decimal('original_amount', 24, 6)->nullable();
                $table->decimal('provider_rate', 24, 10)->nullable();
                $table->string('tied_by', 24);
                $table->date('happened_on')->nullable();
                // The same movement told by a second source: seen, shown and not counted.
                $table->string('repeats', 100)->nullable();
                $table->timestamp('taken_back_at')->nullable();
                $table->timestamps();
            });
        }

        if (!FinishedTable::stands('payment_settlement_shares', lastKey: 'pss_transfer')) {
            Schema::create('payment_settlement_shares', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('item_id');
                $table->string('transfer_key', 100);
                $table->string('statement_key', 100);
                $table->string('reference', 191);
                $table->string('currency', 8);
                $table->decimal('amount', 24, 6);
                // Empty where only a part of the transfer came: whose part it was is not known.
                $table->decimal('arrived', 24, 6)->nullable();
                $table->date('announced_on')->nullable();
                $table->date('arrived_on')->nullable();
                $table->string('bank_reference', 191)->nullable();
                $table->timestamps();
                $table->unique(['item_id', 'transfer_key', 'statement_key'], 'pss_once');
                $table->index('transfer_key', 'pss_transfer');
            });
        }

        if (!FinishedTable::stands('payment_settlement_differences', lastKey: 'psd_in_force')) {
            Schema::create('payment_settlement_differences', static function (Blueprint $table): void {
                $table->id();
                $table->string('about', 16);
                $table->string('about_key', 100);
                $table->string('statement_key', 100)->nullable()->index('psd_statement');
                $table->unsignedBigInteger('item_id')->nullable()->index('psd_item');
                $table->unsignedBigInteger('merchant_account_id')->nullable();
                $table->unsignedBigInteger('profile_id')->nullable();
                $table->string('market', 8)->nullable();
                $table->unsignedBigInteger('company_id')->nullable();
                $table->string('kind', 24);
                $table->string('in_force', 191)->nullable()->unique('psd_in_force');
                $table->string('currency', 8);
                $table->decimal('expected', 24, 6)->nullable();
                $table->decimal('real', 24, 6)->nullable();
                $table->decimal('difference', 24, 6);
                $table->string('state', 24);
                $table->date('since');
                $table->unsignedBigInteger('responsible_id')->nullable();
                $table->string('reason', 32)->nullable();
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('proposed_by')->nullable();
                $table->timestamp('proposed_at')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->timestamps();
                $table->index(['state', 'since'], 'psd_state_since');
                $table->index(['merchant_account_id', 'state'], 'psd_account_state');
            });
        }
    }

    /** What is said here of a payment is written nowhere else, so a table that holds any is not dropped. */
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
