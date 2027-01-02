<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M5AZN takes one number for an order and has no other field of ours, so every parcel needs a number no other parcel of that account was sent
 * under. No existing table can hold it: a shipment's own reference is text, and a number has to stay taken when its shipment has ended.
 *
 * A parcel without a row was sent under the number of its order, as all were before this table, and is still looked for by it.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('m5azn_order_numbers')) {
            return;
        }

        Schema::create('m5azn_order_numbers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_id')->default(0);
            $table->unsignedBigInteger('number');
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('provider_fulfillment_id')->unique('mon_fulfillment_unique');
            $table->timestamps();

            $table->unique(['account_id', 'number'], 'mon_account_number_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m5azn_order_numbers');
    }
};
