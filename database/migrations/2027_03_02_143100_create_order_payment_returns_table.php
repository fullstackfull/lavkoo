<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What came back out of each payment of an order (D1-10): one row for each payment and each time money of the order was given back.
 *
 * `order_payment_shares` says what a payment covered; this says how much of it a refund, the return of an edit or a cancellation has taken out
 * again, in the unit the order is stored in and in the money of the payment. Two sums need it. What is still held of a payment is what it was
 * less these rows, so any number of parts adds up to exactly what was paid. And the money owed is recorded in its own currency even where no
 * wallet could take it: a return of an edit and a cancellation have no refund row to record it on, and one refund out of two payments may owe
 * two currencies, which are never added.
 *
 * Written only while `gcc.storefronts.refunds.from_original_payment` and `gcc.storefronts.payment_accounts.enabled` are both on, in the
 * transaction that gives the money back. Append-only: nothing here is ever changed.
 */
return new class extends Migration {
    private const TABLE = 'order_payment_returns';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->index();

            // The row of `order_payment_shares` it came out of, or 0 for an order none of whose payments recorded what they covered.
            $table->unsignedBigInteger('order_payment_share_id')->default(0);

            // What gave it back, and its id: 'refund' (refund_requests), 'order_edit' (order_edit_histories) or 'cancellation' (the order).
            $table->string('source_type', 16);
            $table->unsignedBigInteger('source_id');

            // In the unit the order is stored in, and what that was worth of the payment.
            $table->decimal('stored_amount', 40, 20);
            $table->decimal('amount', 40, 20);
            $table->string('currency', 8)->nullable();

            // The part of `amount` that goes back through the gateway that took the payment: the gateway writes a row of its own for it when it is
            // sent, and the two are one money.
            $table->decimal('gateway_amount', 40, 20)->default(0);

            $table->timestamp('created_at')->nullable();

            // One give-back takes once out of a payment, however often it is asked for.
            $table->unique(['source_type', 'source_id', 'order_payment_share_id'], 'order_payment_returns_source_share_unique');
        });
    }

    /** What is still held of a payment is worked out from these rows, so a table that has any is not dropped. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (DB::table(self::TABLE)->exists()) {
            throw new RuntimeException('Refunds record what they took out of each payment. Rolling this migration back would forget it.');
        }

        Schema::drop(self::TABLE);
    }
};
