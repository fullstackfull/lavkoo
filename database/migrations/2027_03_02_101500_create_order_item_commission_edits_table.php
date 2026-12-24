<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an edit changed of the commission recorded for one order line.
 *
 * `order_item_commissions` holds one row per line and says what the line is worth now. A row here says what it was worth before one edit and after it, so the
 * sale as it was placed can still be read, and its id is what the ledger entries of that edit are referenced by. One edit changes one line once: the unique
 * key is what makes an edit that is asked for twice write once.
 *
 * Nothing writes here while `gcc.ledgers.follows_an_edit` is off, which is how it ships, and nothing is written at all until this has run.
 */
return new class extends Migration {
    private const TABLE = 'order_item_commission_edits';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('order_details_id');
            $table->unsignedBigInteger('order_edit_history_id');
            $table->unsignedBigInteger('seller_id')->index();
            $table->string('seller_is', 20)->default('seller');
            // Four decimals, as the commission of a line and the seller ledger keep theirs.
            $table->decimal('commissionable_before', 24, 4);
            $table->decimal('commissionable_after', 24, 4);
            $table->decimal('commission_before', 24, 4);
            $table->decimal('commission_after', 24, 4);
            $table->string('currency', 20)->nullable();
            $table->timestamps();

            $table->unique(['order_edit_history_id', 'order_details_id'], 'order_item_commission_edits_once_unique');
        });
    }

    /** The entries of the seller ledger name these rows, and a line's commission before its edits is written nowhere else. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (DB::table(self::TABLE)->exists()) {
            throw new RuntimeException('Edited orders have rows here that the seller ledger refers to. Rolling back would forget what each edit changed.');
        }

        Schema::drop(self::TABLE);
    }
};
