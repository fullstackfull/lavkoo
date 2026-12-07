<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per attempt to pay one `payment_requests` row through a buy-now-pay-later provider (D2-09).
 *
 * Why a table of its own, and not the MyFatoorah one: a card payment is one event, and
 * `myfatoorah_payment_attempts` is shaped for it -- `captured_amount` is what the gateway took, and it is set once.
 * A buy-now-pay-later payment is a PROMISE followed by one or more collections, so three amounts have to be told
 * apart at every moment: what was authorised, what has been captured of it so far, and what has been sent back. The
 * criterion is about exactly that: an order created on the authorisation, and capture, cancel and partial refund
 * recorded per attempt and idempotent.
 *
 * Three decimals, not two, because the Kuwaiti dinar, the Bahraini dinar and the Omani rial have three (ISO 4217)
 * and this platform sells in all six markets. `loyalty_point_transactions` already carries `decimal(24, 3)` for the
 * same reason, so this is the house precision rather than a new one.
 *
 * The money-safety guarantees live in this table's keys, not in application code:
 *
 *   external_identifier  unique  -- our own idempotency key, handed to the provider and echoed back in every
 *                                   notification. Two concurrent "start a payment" requests for one payment_request
 *                                   and attempt number collide HERE instead of creating two authorisations.
 *   provider_reference   unique  -- the provider's own id for the promise, across providers (the provider name is
 *                                   part of the value's meaning, so the pair is unique and this column alone is
 *                                   enough). It makes it impossible for two attempts to claim one authorisation,
 *                                   which is how a tampered notification would release order B on order A's money.
 *   released_at                  -- set exactly once, in the same transaction that flips payment_requests.is_paid.
 *                                   Whoever wins that write is the only one who runs the order hook, so ten
 *                                   identical notifications create one order.
 *
 * It creates no gateway, registers nothing in the payment catalogue and is read by nothing while
 * `gcc.payments.bnpl.mode` is `off`, which is how it ships. An empty table changes no behaviour.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('bnpl_payment_attempts')) {
            return;
        }

        Schema::create('bnpl_payment_attempts', function (Blueprint $table): void {
            $table->id();

            // Which provider's promise this is. Not an enum column: a provider is added by configuration and a
            // schema change to take a second one would be a reason not to.
            $table->string('provider', 32)->index();

            // The payment_requests row this attempt pays. Not a foreign key, for the reason the MyFatoorah table
            // gives: payment_requests uses a char(36) uuid, is written by a trait we do not own, and a cascade from
            // there could delete the only record that a payment happened.
            $table->string('payment_request_id', 36)->index();
            $table->unsignedSmallInteger('attempt_number')->default(1);

            // Our idempotency key, and the only thing a provider notification needs to find this row.
            $table->string('external_identifier', 64)->unique();

            // The provider's own id for the promise. Null until it gives one.
            $table->string('provider_reference', 64)->nullable()->unique();

            // Which market's storefront sold this, frozen at creation. A provider account is confirmed per market
            // (gcc.payments.capabilities), so an attempt that cannot name its market cannot be checked against one.
            $table->char('storefront_country', 2)->nullable()->index();

            // What was asked for, frozen at creation. A notification is compared against THESE, never against a
            // figure that arrives with it.
            $table->decimal('requested_amount', 24, 3);
            $table->char('requested_currency', 3);

            // What the provider committed to pay, and in which currency. Null until an authorisation is verified.
            $table->decimal('authorised_amount', 24, 3)->nullable();
            $table->char('authorised_currency', 3)->nullable();

            // Running totals, each the sum of its own operation rows and each written in the same transaction as
            // the row that moves it. Kept here as well as derivable so that the invariant
            // `captured <= authorised` and `refunded <= captured` can be a cheap read on the hot path.
            $table->decimal('captured_amount', 24, 3)->default(0);
            $table->decimal('refunded_amount', 24, 3)->default(0);

            $table->string('status', 24)->default('created')->index();
            $table->string('mode', 8);                   // test | live, frozen per attempt
            $table->string('platform', 16)->nullable();  // web | app, for the admin monitor

            $table->timestamp('authorised_at')->nullable();
            $table->timestamp('expires_at')->nullable();

            /*
             * Releasing the order is two steps, for the reason the MyFatoorah table states and which is no different
             * here: marking the payment paid is a database write, but the hook creates an order, decrements stock
             * and books a shipment with a courier, and a courier call does not roll back. So they are two marks:
             *
             *   released_at        this attempt won the right to run the hook. Set exactly once.
             *   hook_completed_at  the hook finished. Null while it runs, or if it died.
             *
             * An attempt with released_at set and hook_completed_at null is interrupted work, and it is the one
             * state that can lose an order after the money was promised, so it is queryable rather than inferred.
             */
            $table->timestamp('released_at')->nullable();
            $table->timestamp('hook_completed_at')->nullable();
            $table->unsignedSmallInteger('hook_attempts')->default(0);
            $table->string('hook_error', 255)->nullable();

            // Safe-to-display diagnostics only: the provider's code and message, never a payload and never a token.
            //
            // 96 and not 32, MEASURED: this module's own refusal codes are sentences in snake_case and the longest of them,
            // `an_authorisation_can_only_be_given_up_before_anything_is_captured`, is 65 characters. At 32 a real engine
            // silently stored `the_authorised_amount_is_not_the` for two different refusals and threw under strict mode, which
            // is a refusal path losing the reason it refused. SQLite cannot report it: it keeps whatever length it is given.
            // `BnplRefusalCodesFitTheirColumnTest` reads the codes out of the services and holds this number to them.
            $table->string('last_error_code', 96)->nullable();
            $table->string('last_error_message', 255)->nullable();

            $table->timestamps();

            // Reconciliation's working set: in-flight attempts, oldest first.
            $table->index(['status', 'updated_at'], 'bnpl_attempts_sweep_idx');
            // The recovery sweep's working set: released, but the hook never finished.
            $table->index(['released_at', 'hook_completed_at'], 'bnpl_attempts_recovery_idx');
            // The capture sweep's working set: money promised and not yet taken, per market.
            $table->index(['status', 'storefront_country'], 'bnpl_attempts_capture_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bnpl_payment_attempts');
    }
};
