<?php

use App\Services\Database\FinishedTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every attempt to take money, stored before the provider is called, with the route it was started through (docs/payments/PROGRAM.md, rule 6).
 *
 * One payment (`payment_requests`) has one attempt; paying again is a new payment with an attempt of its own, and `subject` says that the two are for the
 * same thing. The columns of the route are written once. Amounts are decimal text: no engine here turns them into a float on the way.
 *
 * A reference is unique at the provider or inside one merchant of it; `reference_scope` holds which merchant, and is empty where the provider promises
 * more. `payment_attempt_events` keeps what was heard, once each, so that what arrived late, twice or in the wrong order can be read again.
 * `payment_attempt_refunds` counts what was given back, what is asked for and what nobody knows yet.
 */
return new class extends Migration {
    private const TABLES = ['payment_attempt_refunds', 'payment_attempt_events', 'payment_attempts'];

    public function up(): void
    {
        if (!FinishedTable::stands('payment_attempts', lastKey: 'pat_account_created')) {
            Schema::create('payment_attempts', function (Blueprint $table): void {
                $this->code($table->string('id', 36))->primary();
                $this->code($table->string('payment_request_id', 36));
                $this->code($table->string('subject', 64)->nullable());
                $table->unsignedBigInteger('order_id')->nullable();
                $table->string('order_group_id', 191)->nullable();

                $this->code($table->string('market', 8));
                $table->unsignedBigInteger('company_id')->nullable();
                $this->code($table->string('gateway', 64));
                $table->unsignedBigInteger('account_id')->nullable();
                $table->unsignedBigInteger('assignment_id')->nullable();
                $table->string('external_merchant', 100)->nullable();
                $this->code($table->string('region', 32)->nullable());
                $this->code($table->string('environment', 8));
                $table->unsignedInteger('credentials_version')->nullable();
                $table->unsignedBigInteger('settlement_profile_id')->nullable();
                $table->unsignedInteger('settings_version')->default(0);
                $this->code($table->string('amount', 40));
                $this->code($table->string('currency', 8));
                $table->unsignedBigInteger('units')->nullable();
                $this->code($table->string('channel', 16));

                $this->code($table->string('state', 16));
                $table->string('raised', 40)->nullable();
                $table->string('reference_scope', 100)->default('');
                $this->bytes($table->string('provider_reference', 191)->nullable());
                $table->string('idempotency_key', 100)->nullable();
                $table->json('kept')->nullable();
                $table->dateTime('held_until')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('heard_at')->nullable();
                $table->timestamp('collected_at')->nullable();
                // Set by whoever carries out what was paid for, so that it is carried out once and a run that broke off is found.
                $table->string('carrying_out', 16)->nullable();
                $table->timestamp('carried_out_at')->nullable();
                $table->timestamps();

                $table->unique('payment_request_id', 'pat_payment_request');
                $table->unique(['gateway', 'environment', 'reference_scope', 'provider_reference'], 'pat_provider_reference');
                $table->index('subject', 'pat_subject');
                $table->index('order_id', 'pat_order');
                $table->index(['state', 'heard_at'], 'pat_state_heard');
                $table->index('raised', 'pat_raised');
                $table->index(['account_id', 'created_at'], 'pat_account_created');
            });
        }

        if (!FinishedTable::stands('payment_attempt_events', lastKey: 'pae_attempt_fingerprint')) {
            Schema::create('payment_attempt_events', function (Blueprint $table): void {
                $table->id();
                $this->code($table->string('attempt_id', 36));
                $table->string('kind', 32);
                $this->code($table->string('fingerprint', 64));
                $table->string('state', 16)->nullable();
                $table->string('reference', 191)->nullable();
                $table->unsignedBigInteger('units')->nullable();
                $table->string('currency', 8)->nullable();
                $table->string('said', 191)->nullable();
                $table->timestamp('created_at')->nullable();

                $table->unique(['attempt_id', 'fingerprint'], 'pae_attempt_fingerprint');
            });
        }

        if (!FinishedTable::stands('payment_attempt_refunds', lastKey: 'par_state_heard')) {
            Schema::create('payment_attempt_refunds', function (Blueprint $table): void {
                $this->code($table->string('id', 36))->primary();
                $this->code($table->string('attempt_id', 36));
                $this->code($table->string('asked_as', 100));
                $this->code($table->string('amount', 40));
                $this->code($table->string('currency', 8));
                $table->unsignedBigInteger('units')->nullable();
                $this->code($table->string('state', 16));
                $table->string('provider_reference', 191)->nullable();
                $table->unsignedBigInteger('order_id')->nullable();
                $table->unsignedBigInteger('refund_request_id')->nullable();
                $table->string('reason', 500)->nullable();
                $table->string('evidence', 191)->nullable();
                $table->string('said', 191)->nullable();
                $table->unsignedBigInteger('asked_by')->nullable();
                $table->unsignedBigInteger('confirmed_by')->nullable();
                $table->timestamp('heard_at')->nullable();
                $table->timestamps();

                // One asking takes once, however often the button is pressed.
                $table->unique(['attempt_id', 'asked_as'], 'par_attempt_asked_as');
                $table->index(['state', 'heard_at'], 'par_state_heard');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("{$table} says whose account took the money of a payment. Rolling this migration back would forget it.");
            }

            Schema::dropIfExists($table);
        }
    }

    private function code(mixed $column): mixed
    {
        return $this->isMysql() ? $column->charset('ascii')->collation('ascii_bin') : $column;
    }

    /** What a provider calls a payment is compared byte for byte, whatever letters it is in. */
    private function bytes(mixed $column): void
    {
        if ($this->isMysql()) {
            $column->charset('utf8mb4')->collation('utf8mb4_bin');
        }
    }

    private function isMysql(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
};
