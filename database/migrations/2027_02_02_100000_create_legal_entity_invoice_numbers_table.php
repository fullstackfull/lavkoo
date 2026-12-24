<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One invoice number per order, taken from the series of the company that issued it (GCC-13, D1-03).
 *
 * The platform numbers an invoice by the order's own id, and six markets share that one sequence, so two companies in two countries issue
 * invoices whose numbers interleave. A tax authority reads an invoice series as that company's own, unbroken and gapless, which an id
 * shared with five other markets is not.
 *
 * This table is the series: one row per order, holding the number allocated inside its company's series and the text the invoice prints.
 * `(series_key, number)` is unique, so a number cannot be issued twice in one series even if two requests race, and `order_id` is unique,
 * so an order can never be given a second number -- the allocator reads an existing row before it writes one.
 *
 * **Additive and dormant.** Nothing allocates while `gcc.invoice.series.enabled` is off, which is how it ships, nor for a company that has
 * not said from which day it numbers its invoices. An invoice then prints the order id exactly as it prints today: the Saudi invoice is
 * unchanged, byte for byte.
 */
return new class extends Migration
{
    private const TABLE = 'legal_entity_invoice_numbers';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            // The series this number belongs to: legal_entities.invoice_series_key, which the registry freezes on the order.
            $table->string('series_key', 16);
            $table->unsignedBigInteger('number');
            $table->unsignedBigInteger('order_id');
            // Which company's record the series came from, for a reader; the series key is what the number is scoped by.
            $table->unsignedBigInteger('legal_entity_id')->nullable();
            // What the invoice prints, rendered once from the configured format and then frozen: a format that changes later must not
            // change a number already issued.
            $table->string('formatted', 64);
            $table->timestamp('allocated_at')->nullable();
            $table->timestamps();

            $table->unique(['series_key', 'number'], 'invoice_numbers_series_number_unique');
            $table->unique('order_id', 'invoice_numbers_order_unique');
            $table->index('legal_entity_id', 'invoice_numbers_entity_index');
        });
    }

    /** A number that was handed to a customer must not be given out again, so a table that has any is not dropped. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (DB::table(self::TABLE)->exists()) {
            throw new RuntimeException('Invoices have been numbered. Rolling this migration back would forget their numbers and use them a second time.');
        }

        Schema::drop(self::TABLE);
    }
};
