<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a payment covered when it was taken (D1-10): one row for each order a payment paid for.
 *
 * An order's amount moves after it was paid for, and an order can be paid for twice: once at its checkout and again for the due an edit left. So
 * what a stored amount of an order is worth of the money that was taken cannot be worked out from the order on the day it is given back. It is
 * written down when the payment is taken, by {@see \App\Services\Payments\WhatAPaymentCovered}, and read by the refund that follows the original
 * payment ({@see \App\Services\Storefront\RefundPayout}).
 *
 * A row stands on its own: it names the payment by its own id (a row of `payment_requests`, or the wallet's own debit in `wallet_transactions`)
 * and carries that payment's amount and currency, so nothing that happens to either row later changes what is given back. `covered_before` and
 * `covered_in_all` place the order inside a payment that paid for a whole cart, which is what lets the parts of every order of the cart add up to
 * exactly the one amount that was paid. No currency means the unit the customer's wallet is kept in.
 *
 * Additive, and nothing is backfilled: what an order paid before this covered was never recorded, and it is not guessed.
 */
return new class extends Migration {
    private const TABLE = 'order_payment_shares';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->index();

            // 'gateway' or 'wallet', and the payment's own id in the table of that kind. 36 because a `payment_requests` id is a UUID.
            $table->string('payment_type', 16);
            $table->string('payment_id', 36);

            // The payment's own money, as it was taken: the width every money column of the platform has.
            $table->decimal('payment_amount', 40, 20);
            $table->string('payment_currency', 8)->nullable();

            // In the unit the orders are stored in: this order's part, the parts before it and the whole.
            $table->decimal('covered_amount', 40, 20);
            $table->decimal('covered_before', 40, 20)->default(0);
            $table->decimal('covered_in_all', 40, 20);

            $table->timestamp('created_at')->nullable();

            // Once per payment and order, however often the confirmation of the payment arrives.
            $table->unique(['payment_type', 'payment_id', 'order_id'], 'order_payment_shares_payment_order_unique');
        });
    }

    /** What a payment covered cannot be worked out again once the order has moved, so a table that records it is not dropped. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (DB::table(self::TABLE)->exists()) {
            throw new RuntimeException('Payments record what they covered of their orders. Rolling this migration back would forget it.');
        }

        Schema::drop(self::TABLE);
    }
};
