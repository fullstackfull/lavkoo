<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a route from one market to another costs to ship, by weight and by the value of the goods (H1-07).
 *
 * `shipping_zones` rates a DESTINATION: a zone matches the country an address is in, and its figures are the platform's own money at two
 * decimals. A cross-border route is not a destination — Riyadh to Kuwait City and Kuwait City to Riyadh are two different prices, from two
 * different warehouses, quoted in two different currencies — and a zone cannot say either of those things: it has no source, no currency
 * and no route.
 *
 * So a row here is a ROUTE: `source` -> `destination`, with a band of weight and a band of order value, and its figures **in the currency
 * of the storefront the order is sold in**, kept at THREE decimals, because the dinar and the rial have three and a rate rounded to two
 * loses a fils on every parcel.
 *
 * Bands rather than one rate per route, because that is how a courier prices: up to 5 kg one price, 5 to 10 another. A row whose
 * `max_weight` or `max_order_value` is null is "and above", so a route needs as few as one row. `free_over` is kept per row for the same
 * reason a zone has one.
 *
 * **Additive and dormant.** The table starts empty and `gcc.shipping.cross_border_rates.enabled` ships off, so every basket is charged
 * exactly what it is charged today -- the zone rule where a zone serves the destination, and the method's own cost otherwise. The rates
 * themselves are commercial figures and are the owner's to enter; nothing here invents one.
 */
return new class extends Migration
{
    private const TABLE = 'cross_border_shipping_rates';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            // The market the goods leave and the market they arrive in. Two rows for the two directions of one pair, deliberately.
            $table->char('source', 2);
            $table->char('destination', 2);
            // The currency the figures below are typed in: the selling storefront's own money. Never converted at read time.
            $table->char('currency', 3);
            // The band this row prices. `min` is inclusive, `max` is exclusive; a null `max` is "and above".
            $table->decimal('min_weight', 12, 3)->default(0);
            $table->decimal('max_weight', 12, 3)->nullable();
            $table->decimal('min_order_value', 24, 3)->default(0);
            $table->decimal('max_order_value', 24, 3)->nullable();
            // Three decimals, because the dinar and the rial have three; a rate rounded to two loses a fils on every parcel.
            $table->decimal('base_cost', 24, 3)->default(0);
            $table->decimal('per_kg_cost', 24, 3)->default(0);
            $table->decimal('free_over', 24, 3)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->timestamps();

            $table->unique(
                ['source', 'destination', 'min_weight', 'min_order_value'],
                'cross_border_rates_route_band_unique',
            );
            $table->index(['source', 'destination', 'is_active'], 'cross_border_rates_route_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
