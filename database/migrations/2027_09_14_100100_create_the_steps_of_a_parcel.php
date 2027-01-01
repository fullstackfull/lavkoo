<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What was asked of a company for a parcel after it was booked, each ask for itself, and what somebody saw of the goods that came back. The steps of OTO name an OTO parcel, and the events of a shipment only hear what the company tells: neither holds an ask that waits for its answer. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('carrier_parcel_steps')) {
            Schema::create('carrier_parcel_steps', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('provider_fulfillment_id')->index();
                $table->unsignedBigInteger('order_id')->index();
                $table->string('kind', 24);
                $table->string('reference', 80)->unique();
                // Held while an ask has no answer, so that the same is not asked a second time.
                $table->string('open_key', 80)->nullable()->unique();
                $table->string('state', 16)->index();
                $table->string('external_key', 120)->nullable();
                $table->string('answer', 500)->nullable();
                $table->json('units')->nullable();
                // Asked of the customer with this step and with no parcel, in the money of the shipment.
                $table->decimal('cash', 24, 3)->default(0);
                // The company's own word for why the goods come back, where it wants one of a list.
                $table->string('reason', 40)->nullable();
                $table->date('wanted_on')->nullable();
                $table->string('note', 500)->nullable();
                $table->boolean('by_hand')->default(false);
                $table->unsignedBigInteger('asked_by')->nullable();
                $table->timestamp('happened_at')->nullable();
                $table->timestamp('settled_at')->nullable();
                $table->unsignedBigInteger('settled_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('carrier_returned_units')) {
            Schema::create('carrier_returned_units', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('carrier_parcel_step_id');
                $table->unsignedBigInteger('provider_fulfillment_id')->index();
                $table->unsignedBigInteger('order_detail_id')->index();
                $table->unsignedInteger('quantity');
                $table->string('condition', 16);
                $table->unsignedBigInteger('return_shipment_id')->nullable()->index();
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('seen_by')->nullable();
                $table->timestamp('seen_at')->nullable();
                $table->timestamps();
                $table->unique(['carrier_parcel_step_id', 'order_detail_id', 'condition'], 'carrier_returned_units_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('carrier_returned_units');
        Schema::dropIfExists('carrier_parcel_steps');
    }
};
