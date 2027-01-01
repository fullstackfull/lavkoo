<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a parcel sent through OTO needs to be remembered with, and what OTO listed for it. The parcel itself stays a row of `provider_fulfillments`; what stands here
 * has no column there: the carrier chosen behind OTO, its price, its rules, and which units of a line lie in which parcel. Only new tables; no row of an order is touched.
 */
return new class extends Migration
{
    private const TABLES = [
        'oto_return_units', 'oto_returns', 'oto_notifications', 'oto_goods_limits', 'oto_goods_kinds', 'oto_choice_rules', 'oto_quotes',
        'oto_parcel_units', 'oto_parcels', 'oto_pickup_places', 'oto_places',
    ];

    public function up(): void
    {
        $this->places();
        $this->parcels();
        $this->choosing();
        $this->messagesAndReturns();
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), self::TABLES);
    }

    private function places(): void
    {
        if (!Schema::hasTable('oto_places')) {
            Schema::create('oto_places', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('oto_account_id');
                $table->char('country', 2);
                $table->char('identity', 40);
                $table->string('country_word', 120);
                $table->string('state_word', 160)->default('');
                $table->string('city_word', 160);
                $table->string('city_key', 191);
                $table->boolean('takes_delivery')->nullable();
                $table->boolean('takes_pickup')->nullable();
                $table->timestamp('seen_at')->nullable();
                $table->timestamp('missing_since')->nullable();
                $table->timestamps();
                $table->unique(['oto_account_id', 'identity'], 'oto_places_once');
                $table->index(['oto_account_id', 'country', 'city_key'], 'oto_places_by_word');
            });
        }
        if (!Schema::hasTable('oto_pickup_places')) {
            Schema::create('oto_pickup_places', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('oto_account_id');
                $table->string('code', 100);
                $table->string('kind', 16);
                $table->string('title', 191);
                $table->string('city_word', 160)->nullable();
                $table->char('country', 2)->nullable();
                $table->json('hours')->nullable();
                $table->unsignedBigInteger('inventory_location_id')->nullable();
                $table->string('source_mode', 32)->default('own_warehouse');
                $table->boolean('is_used')->default(false);
                $table->timestamp('seen_at')->nullable();
                $table->timestamp('missing_since')->nullable();
                $table->timestamps();
                $table->unique(['oto_account_id', 'code'], 'oto_pickup_places_once');
            });
        }
    }

    private function parcels(): void
    {
        if (!Schema::hasTable('oto_parcels')) {
            Schema::create('oto_parcels', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('provider_fulfillment_id')->unique();
                $table->unsignedBigInteger('order_id')->index();
                $table->unsignedBigInteger('oto_account_id')->index();
                $table->unsignedBigInteger('replaces_fulfillment_id')->nullable()->index();
                $table->string('order_number', 120);
                $table->string('booking_way', 16);
                $table->string('order_state', 12)->default('none');
                $table->string('shipment_state', 12)->default('none');
                $table->string('oto_id', 40)->nullable();
                $table->string('shipment_number', 120)->nullable();
                $table->string('pickup_location_code', 100);
                $table->string('destination_identity', 40)->nullable();
                $table->string('destination_city_word', 160);
                $table->string('destination_state_word', 160)->nullable();
                $table->char('origin_country', 2);
                $table->char('destination_country', 2);
                $table->decimal('weight_kg', 10, 3);
                $table->decimal('length_cm', 10, 2)->nullable();
                $table->decimal('width_cm', 10, 2)->nullable();
                $table->decimal('height_cm', 10, 2)->nullable();
                $table->unsignedSmallInteger('boxes')->default(1);
                $table->unsignedBigInteger('delivery_option_id')->nullable();
                $table->string('option_name', 160)->nullable();
                $table->string('carrier_code', 80)->nullable();
                $table->string('service_kind', 40)->nullable();
                $table->string('delivery_kind', 40)->nullable();
                $table->string('contract', 8)->nullable();
                $table->decimal('carrier_price', 14, 3)->nullable();
                $table->decimal('cash_fee', 14, 3)->nullable();
                $table->decimal('return_fee', 14, 3)->nullable();
                $table->string('price_currency', 8)->nullable();
                $table->timestamp('priced_at')->nullable();
                $table->timestamp('price_valid_until')->nullable();
                $table->decimal('price_to_review', 14, 3)->nullable();
                $table->date('promised_on')->nullable();
                $table->string('cut_off', 40)->nullable();
                $table->decimal('customs_value', 14, 3)->nullable();
                $table->string('customs_currency', 8)->nullable();
                $table->string('customs_description', 191)->nullable();
                $table->timestamp('facts_read_at')->nullable();
                $table->unsignedBigInteger('made_by')->nullable();
                $table->timestamps();
                $table->unique(['oto_account_id', 'order_number'], 'oto_parcels_number_once');
            });
        }
        if (!Schema::hasTable('oto_parcel_units')) {
            Schema::create('oto_parcel_units', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('provider_fulfillment_id');
                $table->unsignedBigInteger('order_id')->index();
                $table->unsignedBigInteger('order_detail_id')->index();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->unsignedInteger('quantity');
                $table->string('sku', 191);
                $table->string('title', 255);
                $table->decimal('line_total', 14, 3)->default(0);
                $table->string('hs_code', 16)->nullable();
                $table->char('origin_country', 2)->nullable();
                $table->timestamps();
                $table->unique(['provider_fulfillment_id', 'order_detail_id'], 'oto_parcel_units_once');
            });
        }
    }

    private function choosing(): void
    {
        if (!Schema::hasTable('oto_quotes')) {
            Schema::create('oto_quotes', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('oto_account_id');
                $table->unsignedBigInteger('order_id')->nullable()->index();
                $table->char('asked_for', 64);
                $table->json('offers');
                $table->timestamp('valid_until')->index();
                $table->timestamps();
                $table->unique(['oto_account_id', 'asked_for'], 'oto_quotes_once');
            });
        }
        if (!Schema::hasTable('oto_choice_rules')) {
            Schema::create('oto_choice_rules', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('oto_account_id')->index();
                $table->string('title', 120);
                $table->unsignedBigInteger('shop_id')->nullable();
                $table->char('market', 2)->nullable();
                $table->string('pickup_location_code', 100)->nullable();
                $table->char('destination_country', 2)->nullable();
                $table->string('rank_by', 16)->default('cheapest');
                $table->json('carriers');
                $table->json('direct_carriers')->nullable();
                $table->boolean('is_used')->default(true);
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('oto_goods_kinds')) {
            Schema::create('oto_goods_kinds', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('category_id');
                $table->string('kind', 24);
                $table->timestamps();
                $table->unique(['category_id', 'kind'], 'oto_goods_kinds_once');
            });
        }
        if (!Schema::hasTable('oto_goods_limits')) {
            Schema::create('oto_goods_limits', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('oto_account_id');
                $table->string('carrier_code', 80);
                $table->string('kind', 24);
                $table->boolean('is_taken');
                $table->timestamps();
                $table->unique(['oto_account_id', 'carrier_code', 'kind'], 'oto_goods_limits_once');
            });
        }
    }

    private function messagesAndReturns(): void
    {
        if (!Schema::hasTable('oto_notifications')) {
            Schema::create('oto_notifications', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('oto_account_id');
                $table->string('kind', 24);
                $table->char('dedupe_key', 64);
                $table->string('order_reference', 120)->nullable()->index();
                $table->string('status_word', 60)->nullable();
                $table->timestamp('happened_at', 3)->nullable();
                $table->boolean('is_signed')->default(false);
                $table->string('outcome', 32)->default('received')->index();
                $table->unsignedSmallInteger('tries')->default(0);
                $table->timestamp('handled_at')->nullable();
                $table->timestamps();
                $table->unique(['oto_account_id', 'dedupe_key'], 'oto_notifications_once');
            });
        }
        if (!Schema::hasTable('oto_returns')) {
            Schema::create('oto_returns', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('provider_fulfillment_id')->index();
                $table->unsignedBigInteger('order_id')->index();
                $table->unsignedBigInteger('oto_account_id');
                $table->string('state', 12)->default('asked');
                $table->string('return_reference', 120)->nullable();
                $table->string('pickup_location_code', 100);
                $table->unsignedBigInteger('delivery_option_id')->nullable();
                $table->string('status_word', 60)->nullable();
                $table->string('last_error_code', 40)->nullable();
                $table->unsignedBigInteger('made_by')->nullable();
                $table->timestamps();
                $table->unique(['oto_account_id', 'return_reference'], 'oto_returns_once');
            });
        }
        if (!Schema::hasTable('oto_return_units')) {
            Schema::create('oto_return_units', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('oto_return_id')->index();
                $table->unsignedBigInteger('order_detail_id');
                $table->string('sku', 191);
                $table->unsignedInteger('quantity');
                $table->timestamps();
            });
        }
    }
};
