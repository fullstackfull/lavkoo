<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The parcels of the shop's own goods for any shipping company, with the decision each was made under, and the goods a company has cleared for its roads.
 *
 * Only new tables and three switches that are off. No row of an order or of a parcel that stands is touched.
 */
return new class extends Migration
{
    private const SWITCHES = ['makes_parcels', 'asks_steps', 'takes_statements'];

    public function up(): void
    {
        if (!Schema::hasTable('carrier_parcels')) {
            Schema::create('carrier_parcels', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('provider_fulfillment_id')->unique();
                $table->unsignedBigInteger('order_id')->index();
                $table->string('provider', 32);
                $table->string('account_key', 20)->default('');
                // The name every booking of this parcel is asked under, for good.
                $table->string('booking_reference', 120);
                $table->unsignedBigInteger('replaces_fulfillment_id')->nullable()->index();
                $table->string('role', 32);
                $table->string('way', 16)->default('direct');
                $table->string('service', 80)->default('');
                $table->string('carrier_name', 80)->default('');
                $table->string('rule_reference', 80)->nullable();
                $table->string('reason', 191)->nullable();
                $table->decimal('price', 18, 4)->nullable();
                $table->string('price_currency', 3)->nullable();
                $table->boolean('price_is_estimate')->default(true);
                $table->string('leaves_from', 100)->default('');
                // A seal of the address the decision was made for. The address itself stays on the order, where it is guarded.
                $table->char('address_seal', 64);
                $table->date('promised_on')->nullable();
                $table->timestamp('decided_at')->nullable();
                // The company was asked for it and nobody knows yet what became of it: even cancelled here, it keeps its units.
                $table->boolean('may_be_there')->default(false);
                $table->unsignedBigInteger('made_by')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_key', 'booking_reference'], 'carrier_parcels_booked_once');
            });
        }

        if (!Schema::hasTable('carrier_parcel_units')) {
            Schema::create('carrier_parcel_units', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('provider_fulfillment_id');
                $table->unsignedBigInteger('order_id')->index();
                $table->unsignedBigInteger('order_detail_id')->index();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->string('variant_key', 191)->default('');
                $table->unsignedInteger('quantity');
                $table->string('sku', 191);
                $table->string('title', 255);
                $table->decimal('line_total', 14, 3)->default(0);
                $table->timestamps();
                $table->unique(['provider_fulfillment_id', 'order_detail_id'], 'carrier_parcel_units_once');
            });
        }

        if (!Schema::hasTable('carrier_goods_clearances')) {
            Schema::create('carrier_goods_clearances', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 32);
                $table->string('account_key', 20)->default('');
                // An empty service or road stands for every one of them.
                $table->string('service', 80)->default('');
                $table->string('road', 5)->default('');
                $table->string('kind', 24);
                $table->string('proof', 500);
                $table->date('valid_until')->nullable();
                $table->unsignedBigInteger('cleared_by')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_key', 'service', 'road', 'kind'], 'carrier_goods_clearances_once');
            });
        }

        foreach (self::SWITCHES as $switch) {
            if (Schema::hasTable('carrier_desks') && !Schema::hasColumn('carrier_desks', $switch)) {
                Schema::table('carrier_desks', static function (Blueprint $table) use ($switch): void {
                    $table->boolean($switch)->default(false);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::SWITCHES as $switch) {
            if (Schema::hasColumn('carrier_desks', $switch)) {
                Schema::table('carrier_desks', static function (Blueprint $table) use ($switch): void {
                    $table->dropColumn($switch);
                });
            }
        }
        array_map(Schema::dropIfExists(...), ['carrier_goods_clearances', 'carrier_parcel_units', 'carrier_parcels']);
    }
};
