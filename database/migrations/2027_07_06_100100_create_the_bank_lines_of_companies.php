<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The accounts of the companies at their banks, each line the bank wrote, and what each amount of a line was used for, once.
 *
 * No table that stands can hold them: the bank file of the sellers' settlements is written out and never read back, and the statements of gateways and carriers
 * say what was sent, not what arrived. One line may pay several payouts and one payout may come in several lines, so the use is a row of its own.
 */
return new class extends Migration {
    private const TABLES = ['channel_bank_uses', 'channel_bank_lines', 'channel_bank_accounts'];

    public function up(): void
    {
        if (!Schema::hasTable('channel_bank_accounts')) {
            Schema::create('channel_bank_accounts', static function (Blueprint $table): void {
                $table->id();
                $table->string('name', 160);
                // Only its last letters: nothing here pays, so the whole number is not needed.
                $table->string('ending', 8)->default('');
                $table->unsignedBigInteger('legal_entity_id')->nullable()->index();
                $table->string('storefront_country', 8)->default('')->index();
                $table->string('currency', 8);
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('channel_bank_lines')) {
            Schema::create('channel_bank_lines', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('bank_account_id');
                $table->unsignedBigInteger('file_id')->nullable()->index();
                // `file` or `odoo`.
                $table->string('came_by', 8);
                $table->unsignedInteger('line')->default(0);
                $table->date('booked_on');
                $table->date('value_on')->nullable();
                $table->string('currency', 8);
                $table->decimal('amount', 20, 6);
                // What the bank says it kept of it, and what was sent before it was exchanged. Empty where it does not say.
                $table->decimal('charge', 20, 6)->nullable();
                $table->string('sent_currency', 8)->nullable();
                $table->decimal('sent_amount', 20, 6)->nullable();
                $table->string('reference', 191)->nullable();
                $table->string('description', 500)->nullable();
                $table->string('in_force', 64)->nullable()->unique('channel_bank_lines_in_force');
                $table->string('alike_key', 64);
                $table->boolean('may_repeat')->default(false);
                $table->unsignedBigInteger('reversed_by_id')->nullable()->index();
                $table->timestamps();
                $table->index(['bank_account_id', 'booked_on'], 'channel_bank_lines_day');
                $table->index(['bank_account_id', 'alike_key'], 'channel_bank_lines_alike');
            });
        }

        if (!Schema::hasTable('channel_bank_uses')) {
            Schema::create('channel_bank_uses', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('bank_line_id')->index();
                $table->unsignedBigInteger('payout_id')->nullable()->index();
                // For a fee the bank line itself took: the statement it belongs to and its kind.
                $table->unsignedBigInteger('statement_id')->nullable()->index();
                $table->string('fee_kind', 32)->nullable();
                // Of the line, in the currency of the account.
                $table->decimal('amount', 20, 6);
                // Of the payout, in its own currency.
                $table->decimal('settled', 20, 6)->nullable();
                $table->string('settled_currency', 8)->nullable();
                $table->decimal('bank_fee', 20, 6)->default(0);
                $table->decimal('rate', 20, 10)->nullable();
                $table->date('rate_day')->nullable();
                $table->string('rate_from', 16)->nullable();
                $table->decimal('exchange_difference', 20, 6)->nullable();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->timestamp('taken_back_at')->nullable();
                $table->timestamps();
            });
        }
    }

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
