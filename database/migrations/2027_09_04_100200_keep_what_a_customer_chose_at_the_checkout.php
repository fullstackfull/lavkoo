<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The way of delivery a customer took at the checkout, first beside the basket and then beside its order. It is a wish and has no price, so it is not a row of
 * `cart_shippings`, which says what the customer pays; and it is there before any parcel, so it is not one of `oto_parcels`. It holds no word about the customer.
 */
return new class extends Migration
{
    private const TABLE = 'oto_checkout_choices';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }
        Schema::create(self::TABLE, static function (Blueprint $table): void {
            $table->id();
            $table->string('cart_group_id', 191)->nullable()->unique('oto_checkout_choices_by_basket');
            $table->unsignedBigInteger('order_id')->nullable()->unique('oto_checkout_choices_by_order');
            $table->unsignedBigInteger('oto_account_id')->index();
            $table->unsignedBigInteger('delivery_option_id');
            $table->string('option_name', 160);
            $table->string('carrier_code', 80);
            $table->string('service_kind', 40);
            $table->string('delivery_kind', 40);
            $table->string('contract', 8);
            $table->date('promised_on')->nullable();
            $table->date('slot_day')->nullable();
            $table->string('slot_from', 16)->nullable();
            $table->string('slot_to', 16)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
