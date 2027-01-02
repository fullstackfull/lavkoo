<?php

use App\Services\Database\FinishedTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which account takes which money, who sells where, and who may collect for whom (docs/payments/PROGRAM.md, rules 2 and 3).
 *
 * `payment_account_assignments`: one row for one account, market, company and currency. An empty list of channels or ways opens nothing. Its number stays
 * for good, because an attempt and a settlement point at it: what is taken out of the settings is switched off and not deleted.
 *
 * `payment_seller_appointments`: a company is named the seller of a market other than its own, from a day, by a person, on a paper.
 *
 * `payment_collection_mandates`: a company collects for another one, where a paper says so and the provider allows it.
 *
 * A company of 0 is the shop itself, in a shop that registers no companies. All three ship empty.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!FinishedTable::stands('payment_account_assignments', lastKey: 'paa_market_currency_gateway')) {
            Schema::create('payment_account_assignments', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('account_id');
                $this->code($table->string('gateway', 64));
                $this->code($table->string('market', 8));
                $table->unsignedBigInteger('company_id')->default(0);
                $this->code($table->string('currency', 8));
                $table->json('channels')->nullable();
                $table->json('methods')->nullable();
                $table->decimal('min_amount', 24, 3)->nullable();
                $table->decimal('max_amount', 24, 3)->nullable();
                $table->unsignedInteger('priority')->default(100);
                $table->boolean('is_on')->default(false);
                $table->dateTime('starts_at')->nullable();
                $table->dateTime('ends_at')->nullable();
                $this->code($table->string('settlement_currency', 8)->nullable());
                $table->string('contract_reference', 191)->nullable();
                $table->timestamps();

                $table->unique(['account_id', 'market', 'company_id', 'currency'], 'paa_account_market_company_currency');
                $table->index(['market', 'currency', 'gateway'], 'paa_market_currency_gateway');
            });
        }

        if (!FinishedTable::stands('payment_seller_appointments', lastKey: 'psa_market_starts')) {
            Schema::create('payment_seller_appointments', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('company_id');
                $this->code($table->string('market', 8));
                $table->dateTime('starts_at');
                $table->dateTime('ends_at')->nullable();
                $this->paper($table);
                $table->timestamps();

                $table->index(['market', 'starts_at'], 'psa_market_starts');
            });
        }

        if (!FinishedTable::stands('payment_collection_mandates', lastKey: 'pcm_account_company_market')) {
            Schema::create('payment_collection_mandates', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('account_id');
                $table->unsignedBigInteger('selling_company_id');
                $this->code($table->string('market', 8));
                $table->dateTime('starts_at');
                $table->dateTime('ends_at')->nullable();
                // Where the provider says that this merchant may collect for that company. Without it the mandate is not in force.
                $table->string('provider_confirmation', 191)->nullable();
                $this->paper($table);
                $table->timestamps();

                $table->index(['account_id', 'selling_company_id', 'market'], 'pcm_account_company_market');
            });
        }
    }

    /** Payments point at these rows, so a table that holds any is not dropped. */
    public function down(): void
    {
        foreach (['payment_collection_mandates', 'payment_seller_appointments', 'payment_account_assignments'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("{$table} says who sells and who collects. Rolling this migration back would forget it.");
            }

            Schema::dropIfExists($table);
        }
    }

    private function paper(Blueprint $table): void
    {
        $table->string('document_reference', 191);
        $table->string('note', 500)->nullable();
        $table->unsignedBigInteger('written_by')->nullable();
        $table->unsignedBigInteger('approved_by')->nullable();
        $table->timestamp('approved_at')->nullable();
        $table->unsignedBigInteger('revoked_by')->nullable();
        $table->timestamp('revoked_at')->nullable();
    }

    private function code(mixed $column): void
    {
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $column->charset('ascii')->collation('ascii_bin');
        }
    }
};
