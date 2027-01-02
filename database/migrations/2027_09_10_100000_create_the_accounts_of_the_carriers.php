<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The accounts a shop holds at its companies for shipping, each a row and never a country, and what the owner opened in each: roles, operations and roads.
 *
 * `provider` and `account_id` name an account together. An account of a carrier that stood before is named by the number it has there, and what is written
 * here for it is laid over how it is set up; where nothing is written it is read as it always was. Nothing that stood is changed or copied.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('carrier_accounts')) {
            Schema::create('carrier_accounts', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 40);
                $table->string('name', 120);
                $table->string('branch', 20);
                $table->char('country', 2);
                $table->string('environment', 8)->default('test');
                $table->boolean('enabled')->default(false);
                $table->char('storefront_country', 2)->nullable();
                $table->unsignedBigInteger('legal_entity_id')->nullable()->index();
                $table->string('merchant_number', 80)->nullable();
                $table->string('contract_number', 100)->nullable();
                $table->string('contract_version', 40)->nullable();
                $table->date('contract_from')->nullable();
                $table->date('contract_until')->nullable();
                $table->string('contract_proof', 500)->nullable();
                $table->timestamp('contract_proved_at')->nullable();
                $table->unsignedBigInteger('contract_proved_by')->nullable();
                $table->string('plan', 80)->nullable();
                $table->string('catalogue_currency', 3)->nullable();
                $table->string('parcel_currency', 3)->nullable();
                $table->string('cash_currency', 3)->nullable();
                $table->string('settlement_currency', 3)->nullable();
                $table->string('public_key', 40)->unique();
                $table->text('credentials')->nullable();
                $table->json('settings')->nullable();
                $table->timestamp('checked_at')->nullable();
                $table->boolean('check_passed')->nullable();
                $table->string('check_said', 255)->nullable();
                $table->timestamp('stopped_at')->nullable();
                $table->unsignedBigInteger('stopped_by')->nullable();
                $table->string('stopped_because', 255)->nullable();
                $table->timestamps();
                $table->index(['provider', 'environment'], 'carrier_accounts_provider_index');
            });
        }

        if (!Schema::hasTable('carrier_account_roles')) {
            Schema::create('carrier_account_roles', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 40);
                $table->unsignedBigInteger('account_id');
                $table->string('service', 40)->default('');
                $table->string('role', 24);
                $table->boolean('is_proved')->nullable();
                $table->string('proof', 500)->nullable();
                $table->date('proved_on')->nullable();
                $table->unsignedBigInteger('proved_by')->nullable();
                $table->boolean('is_chosen')->nullable();
                $table->unsignedBigInteger('chosen_by')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_id', 'service', 'role'], 'carrier_account_roles_once');
            });
        }

        if (!Schema::hasTable('carrier_account_operations')) {
            Schema::create('carrier_account_operations', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 40);
                $table->unsignedBigInteger('account_id');
                $table->string('service', 40)->default('');
                $table->string('operation', 24);
                $table->string('mode', 16)->default('closed');
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_id', 'service', 'operation'], 'carrier_account_operations_once');
            });
        }

        if (!Schema::hasTable('carrier_account_roads')) {
            Schema::create('carrier_account_roads', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 40);
                $table->unsignedBigInteger('account_id');
                $table->string('service', 40)->default('');
                $table->char('from_country', 2);
                $table->char('to_country', 2);
                // Three facts side by side. Empty is "nobody said", which is not "no".
                $table->boolean('terms_say')->nullable();
                $table->string('terms_source', 500)->nullable();
                $table->string('terms_version', 40)->nullable();
                $table->date('terms_read_on')->nullable();
                $table->boolean('is_proved')->nullable();
                $table->string('proof', 500)->nullable();
                $table->date('proved_on')->nullable();
                $table->unsignedBigInteger('proved_by')->nullable();
                $table->boolean('is_chosen')->nullable();
                $table->unsignedBigInteger('chosen_by')->nullable();
                $table->date('valid_from')->nullable();
                $table->date('valid_until')->nullable();
                // Collecting cash is an agreement of its own, with the same three facts.
                $table->boolean('cash_terms_say')->nullable();
                $table->boolean('cash_is_proved')->nullable();
                $table->string('cash_proof', 500)->nullable();
                $table->boolean('cash_is_chosen')->nullable();
                $table->string('cash_currency', 3)->nullable();
                $table->decimal('most_cash', 24, 3)->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_id', 'service', 'from_country', 'to_country'], 'carrier_account_roads_once');
            });
        }
    }

    public function down(): void
    {
        foreach (['carrier_account_roads', 'carrier_account_operations', 'carrier_account_roles', 'carrier_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
