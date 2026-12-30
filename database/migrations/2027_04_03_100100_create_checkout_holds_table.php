<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The units somebody is paying for right now, kept for them until the payment is answered or the time is over.
 *
 * `inventory_reservations` is not the place: its rows are orders of sales channels on a location, and the reconcilers of the channels read each one as an order that has to
 * be sent. A row here is a few minutes old, belongs to a shopper and not to an order, and is gone when the order is written.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('checkout_holds')) {
            return;
        }

        Schema::create('checkout_holds', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('variant', 191)->default('');
            $table->unsignedInteger('quantity');
            // As in the baskets: a guest's number may be the number of another person's account, so the two are kept apart.
            $table->unsignedBigInteger('customer_id');
            $table->boolean('is_guest')->default(false);
            $table->dateTime('expires_at');
            $table->timestamps();

            $table->index(['product_id', 'expires_at'], 'checkout_holds_product_idx');
            $table->index(['customer_id', 'is_guest'], 'checkout_holds_shopper_idx');
            $table->index('expires_at', 'checkout_holds_expiry_idx');
        });
    }

    /** What a payment holds is over in minutes, so nothing is lost with the table. */
    public function down(): void
    {
        Schema::dropIfExists('checkout_holds');
    }
};
