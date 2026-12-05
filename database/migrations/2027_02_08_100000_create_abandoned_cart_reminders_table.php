<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The table the abandoned-cart reminder writes before it sends, which NO migration created (axis-I, the reminder-ledger criterion).
 *
 * The behaviour has shipped for a while and is tested: `cart:remind-abandoned` writes a row to `abandoned_cart_reminders` keyed by
 * `(cart_group_id, stage)` BEFORE the mail leaves, so a run that dies after the insert sends nothing a second time. What was missing is
 * the TABLE. Nothing in this repository created it -- no migration, no SQL file -- and the code is written around that: `CartManager`
 * asks `Schema::hasTable()` before it marks a reminded cart recovered and swallows anything that goes wrong, because "reporting is not
 * worth an order", and the reminder test builds the schema itself.
 *
 * So the dedupe rule was proved twice over in PHP and never once in the database, which is the half that matters: the guard in
 * `AbandonedCartService::findAbandoned()` is a READ, and two workers of one schedule both pass a read before either writes. The unique
 * key is what makes the second insert fail instead of sending a second reminder to the same customer about the same cart -- and until
 * now that key existed only inside a test's own `Schema::create`.
 *
 * **Additive and safe to run on an installation that already has the table**, which is how this has to be written: an installation whose
 * dump created it keeps every row, because the migration returns without touching anything. One that does not gets the table the code has
 * always expected, with the key. The columns are those of {@see \App\Models\AbandonedCartReminder} and of the test's own schema, so the
 * three statements of this shape agree.
 *
 * Nothing here switches the reminder on: it reads `abandoned_cart_reminder_status` from `business_settings` and is a scheduled command
 * either way.
 */
return new class extends Migration
{
    private const TABLE = 'abandoned_cart_reminders';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            // The cart the reminder is about. Deliberately NOT a foreign key to `carts`: those rows are deleted when the order is placed,
            // and the ledger has to survive exactly that moment -- which is when a recovery is recorded against it.
            $table->string('cart_group_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->boolean('is_guest')->default(false);
            $table->string('email');
            // Which reminder of the series this is. One row per cart group and stage, so stage 2 of a cart reminded at stage 1 is a second
            // row rather than an update: what was sent, and when, is a history and not a state.
            $table->unsignedInteger('stage')->default(1);
            $table->decimal('cart_value', 16, 2)->default(0);
            $table->unsignedInteger('item_count')->default(0);
            // Written BEFORE the mail is attempted, which is what makes the behaviour at-most-once rather than once: a reminder whose send
            // throws is never delivered and nothing retries it. That is the shipped behaviour and this column does not change it.
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('clicked_at')->nullable();
            $table->dateTime('recovered_at')->nullable();
            $table->unsignedBigInteger('recovered_order_id')->nullable();
            $table->timestamps();

            // The rule itself, in the database: one reminder per cart group and stage, whatever two workers of one schedule both read.
            $table->unique(['cart_group_id', 'stage'], 'abandoned_cart_reminders_group_stage_unique');
            // What the command sweeps by (the stage it is sending and what has not been sent) and what the admin counters read.
            $table->index(['stage', 'sent_at'], 'abandoned_cart_reminders_stage_sent_index');
            $table->index('recovered_at', 'abandoned_cart_reminders_recovered_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
