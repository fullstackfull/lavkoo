<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the customer pays for a parcel and what the contract said it costs, as both stood when it was decided. Beside the decisions and not in them, because
 * who may read where a parcel goes may not for that read what the shop pays. What the company billed stays in the ledger of costs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('who_ships_prices')) {
            return;
        }

        Schema::create('who_ships_prices', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('decision_id')->unique('who_ships_prices_once');
            $table->unsignedBigInteger('order_id')->index();
            $table->string('customer_pays', 40)->nullable();
            $table->string('currency', 8)->nullable();
            $table->text('tariff')->nullable();
            $table->text('why_unknown')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('who_ships_prices');
    }
};
