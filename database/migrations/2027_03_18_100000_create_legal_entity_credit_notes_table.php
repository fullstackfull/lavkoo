<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One credit note for each time money of an invoiced order was given back, numbered by the company that sold it (R-018, i:859).
 *
 * An invoice that was paid and then given back in part stands in the company's books at its whole amount until a paper of the company's own says otherwise.
 * This table is the series of those papers: `(series_key, number)` is unique, so a number cannot be used twice, and `(source_type, source_id)` is unique, so
 * one refund cannot be given two notes.
 *
 * Every row keeps what its paper prints -- its number, the invoice it is of, the amount and its currency -- because a paper that was handed over must read
 * the same when it is opened again.
 *
 * **Additive and dormant.** Nothing is written while `gcc.invoice.credit_notes.enabled` is off, which is how it ships, nor without a format, which is the
 * owner's decision and has no default, nor for an order whose invoice has no number of its company.
 */
return new class extends Migration
{
    private const TABLE = 'legal_entity_credit_notes';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->string('series_key', 16);
            $table->unsignedBigInteger('number');
            $table->unsignedBigInteger('order_id')->index();

            // What gave the money back, and its id: 'refund' (refund_requests), 'cancellation' (the order) or 'gateway' (myfatoorah_refunds).
            $table->string('source_type', 16);
            $table->unsignedBigInteger('source_id');

            $table->unsignedBigInteger('legal_entity_id')->nullable();
            $table->string('formatted', 64);
            $table->string('invoice_number', 64);

            // In the money the paper prints it in, which is the money of the invoice.
            $table->decimal('amount', 40, 20);
            $table->string('currency', 8);

            $table->timestamp('allocated_at')->nullable();
            $table->timestamps();

            $table->unique(['series_key', 'number'], 'credit_notes_series_number_unique');
            $table->unique(['source_type', 'source_id'], 'credit_notes_source_unique');
            $table->index('legal_entity_id', 'credit_notes_entity_index');
        });
    }

    /** A number that was handed to a customer must not be given out again, so a table that has any is not dropped. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (DB::table(self::TABLE)->exists()) {
            throw new RuntimeException('Credit notes have been issued. Rolling this migration back would forget their numbers and use them a second time.');
        }

        Schema::drop(self::TABLE);
    }
};
