<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How many units of which line of an order lie in a parcel, so that an order can leave in more than one.
 *
 * **Additive.** One new table, empty. A parcel without a row here holds the whole order, which is what every parcel did until now.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('order_fulfillment_lines')) {
            Schema::create('order_fulfillment_lines', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_fulfillment_id');
                $table->unsignedBigInteger('order_detail_id')->index('ofl_detail_idx');
                $table->unsignedInteger('units');
                $table->timestamps();

                $table->unique(['order_fulfillment_id', 'order_detail_id'], 'ofl_parcel_line_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_fulfillment_lines');
    }
};
