<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a parcel handed to a carrier without a platform between is remembered with, its collections, and the files of a carrier that is worked with by
 * hand. Only new tables; no row of an order is touched.
 */
return new class extends Migration
{
    private const TABLES = ['direct_file_rows', 'direct_files', 'direct_parcel_units', 'direct_parcels', 'direct_pickups'];

    public function up(): void
    {
        $this->pickups();
        $this->parcels();
        $this->files();
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), self::TABLES);
    }

    private function pickups(): void
    {
        if (!Schema::hasTable('direct_pickups')) {
            Schema::create('direct_pickups', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 40);
                $table->unsignedBigInteger('account_id');
                $table->string('reference', 60);
                $table->string('place_code', 60);
                $table->string('state', 16)->default('none');
                $table->string('cancel_state', 16)->default('none');
                $table->string('carrier_number', 80)->nullable();
                $table->string('carrier_guid', 80)->nullable();
                $table->dateTime('ready_at');
                $table->dateTime('latest_at');
                $table->dateTime('closes_at');
                $table->string('status_word', 100)->nullable();
                $table->string('status_text', 255)->nullable();
                $table->unsignedBigInteger('made_by')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_id', 'reference'], 'direct_pickups_once');
            });
        }
    }

    private function parcels(): void
    {
        if (!Schema::hasTable('direct_parcels')) {
            Schema::create('direct_parcels', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('provider_fulfillment_id')->nullable()->unique('direct_parcels_of_a_shipment');
                $table->unsignedBigInteger('order_id')->index();
                $table->string('direction', 12)->default('delivery');
                $table->unsignedBigInteger('returns_fulfillment_id')->nullable()->index();
                $table->string('channel', 12);
                $table->string('provider', 40);
                $table->unsignedBigInteger('account_id');
                $table->string('environment', 8);
                $table->string('carrier', 80);
                $table->string('account_entity', 20)->nullable();
                $table->char('account_country', 2)->nullable();
                $table->string('service', 40)->nullable();
                $table->string('service_kind', 40)->nullable();
                $table->string('reference', 60);
                $table->string('number_state', 12)->default('none');
                $table->string('waybill_number', 80)->nullable();
                $table->string('booking_state', 12)->default('none');
                $table->string('place_code', 60);
                $table->char('origin_country', 2);
                $table->char('destination_country', 2);
                $table->string('city_word', 160);
                $table->string('state_word', 160)->nullable();
                $table->decimal('weight_kg', 10, 3);
                $table->decimal('volumetric_kg', 10, 3)->nullable();
                $table->decimal('charged_kg', 10, 3)->nullable();
                $table->decimal('length_cm', 10, 2)->nullable();
                $table->decimal('width_cm', 10, 2)->nullable();
                $table->decimal('height_cm', 10, 2)->nullable();
                $table->unsignedSmallInteger('boxes')->default(1);
                $table->decimal('customs_value', 14, 3)->nullable();
                $table->string('customs_currency', 8)->nullable();
                $table->decimal('price', 14, 3)->nullable();
                $table->decimal('price_tax', 14, 3)->nullable();
                $table->string('price_currency', 8)->nullable();
                $table->json('price_parts')->nullable();
                $table->timestamp('priced_at')->nullable();
                $table->decimal('price_to_review', 14, 3)->nullable();
                $table->unsignedBigInteger('pickup_id')->nullable()->index();
                $table->string('status_word', 100)->nullable();
                $table->string('status_text', 255)->nullable();
                $table->timestamp('status_at')->nullable();
                $table->unsignedBigInteger('made_by')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_id', 'reference'], 'direct_parcels_reference_once');
                $table->unique(['provider', 'account_id', 'waybill_number'], 'direct_parcels_waybill_once');
            });
        }
        if (!Schema::hasTable('direct_parcel_units')) {
            Schema::create('direct_parcel_units', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('direct_parcel_id');
                $table->unsignedBigInteger('provider_fulfillment_id')->nullable()->index();
                $table->unsignedBigInteger('order_id')->index();
                $table->unsignedBigInteger('order_detail_id')->index();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->unsignedInteger('quantity');
                $table->string('sku', 191);
                $table->string('title', 255);
                $table->decimal('line_total', 14, 3)->default(0);
                $table->timestamps();
                $table->unique(['direct_parcel_id', 'order_detail_id'], 'direct_parcel_units_once');
            });
        }
    }

    private function files(): void
    {
        if (!Schema::hasTable('direct_files')) {
            Schema::create('direct_files', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 40);
                $table->unsignedBigInteger('account_id');
                $table->string('kind', 16);
                $table->string('name', 191);
                $table->char('fingerprint', 64);
                $table->string('state', 12)->default('seen');
                $table->unsignedInteger('rows_read')->default(0);
                $table->unsignedInteger('rows_taken')->default(0);
                $table->unsignedBigInteger('made_by')->nullable();
                $table->timestamp('taken_at')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_id', 'kind', 'fingerprint'], 'direct_files_once');
            });
        }
        if (!Schema::hasTable('direct_file_rows')) {
            Schema::create('direct_file_rows', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('direct_file_id')->index();
                $table->unsignedInteger('line');
                $table->string('verdict', 24);
                // Filled once the row was taken, so that the same row out of another file is known. Two rows that were only looked at are free to be alike.
                $table->char('taken_once', 64)->nullable()->unique('direct_file_rows_once');
                $table->unsignedBigInteger('direct_parcel_id')->nullable()->index();
                $table->string('reference', 60)->nullable();
                $table->string('waybill_number', 80)->nullable();
                $table->string('state_word', 40)->nullable();
                $table->timestamp('happened_at')->nullable();
                $table->string('statement_number', 80)->nullable();
                $table->decimal('collected', 14, 3)->nullable();
                $table->decimal('fees', 14, 3)->nullable();
                $table->decimal('transferred', 14, 3)->nullable();
                $table->string('currency', 8)->nullable();
                $table->date('transferred_on')->nullable();
                $table->decimal('expected', 14, 3)->nullable();
                $table->timestamps();
            });
        }
    }
};
