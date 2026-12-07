<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per capture, cancel or refund asked of a buy-now-pay-later provider, per attempt (D2-09).
 *
 * The criterion is "capture, cancel and partial refund are recorded PER ATTEMPT and are IDEMPOTENT", and both halves
 * are this table. Recorded, because a running total on the attempt says how much was captured and never how many
 * times or against which provider operation -- and a partial refund disputed by a customer is a question about one
 * operation, not about a total. Idempotent, because of this key:
 *
 *   (attempt_id, operation, idempotency_key)  unique
 *
 * That is the guarantee, and it is in the database rather than in a service. A retried request, a replayed webhook, a
 * double-clicked admin button and two queue workers racing all collide on it, and the loser reads the winner's row
 * instead of moving money a second time. Application code that forgot to check would still be safe; code that checks
 * first and writes second would not be, which is why the check is not the mechanism.
 *
 * `provider_reference` is the provider's own id for its side of the operation, which arrives in the RESPONSE and so
 * cannot be the idempotency key: the key has to exist before the request is sent, or a request that times out after
 * the provider acted could be sent again. It is recorded, and uniquely, so that a notification about one operation
 * finds exactly one row.
 *
 * Nothing writes here while `gcc.payments.bnpl.mode` is `off`, which is how it ships.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('bnpl_attempt_operations')) {
            return;
        }

        Schema::create('bnpl_attempt_operations', function (Blueprint $table): void {
            $table->id();

            // This one IS a foreign key: an operation without its attempt is a movement of money against nothing,
            // and the attempt row is never deleted by anything (there is no code path that deletes one).
            $table->foreignId('attempt_id')->constrained('bnpl_payment_attempts')->cascadeOnDelete();

            $table->string('operation', 16);

            /*
             * Our key for THIS request, chosen before it is sent. The unique key below is what makes the operation
             * happen once; see the class comment for why the provider's own reference cannot play that part.
             */
            $table->string('idempotency_key', 64);

            // The provider's id for its side of the operation, from the response. Null until it answers.
            $table->string('provider_reference', 64)->nullable();

            // What this operation moves. Three decimals for the three-decimal currencies, as on the attempt.
            // A cancel moves nothing and carries 0, rather than null, so that SUM() over a column needs no coalesce.
            $table->decimal('amount', 24, 3)->default(0);
            $table->char('currency', 3);

            // requested -> succeeded | failed. An operation is written BEFORE the provider is called, so a request
            // that never comes back leaves a `requested` row: the one state that needs a person or a sweep, and it
            // is queryable rather than inferred.
            $table->string('state', 16)->default('requested')->index();

            // Who asked. Null for a sweep or a provider-initiated notification, which is itself information.
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->string('requested_by_type', 24)->nullable();

            // Why, for a refund: the reason an operator typed. Never a payload, never a token.
            $table->string('reason', 255)->nullable();

            // 96 for the reason the attempts table's own column gives: the longest refusal code this module can write is 65
            // characters, and at 32 a real engine truncated two different refusals to the same string.
            $table->string('last_error_code', 96)->nullable();
            $table->string('last_error_message', 255)->nullable();

            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            // THE guarantee of this table.
            $table->unique(['attempt_id', 'operation', 'idempotency_key'], 'bnpl_ops_once_idx');
            // A notification names a provider operation and has to find one row.
            $table->unique(['provider_reference'], 'bnpl_ops_provider_reference_idx');
            // The totals, and the sweep for operations that were asked for and never answered.
            $table->index(['attempt_id', 'operation', 'state'], 'bnpl_ops_totals_idx');
            $table->index(['state', 'created_at'], 'bnpl_ops_unanswered_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bnpl_attempt_operations');
    }
};
