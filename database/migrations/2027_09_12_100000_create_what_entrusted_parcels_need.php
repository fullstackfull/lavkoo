<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What is remembered of a parcel a company takes directly, and what that company listed for it. Only new tables; no row of an order is touched.
 *
 * No table that stands can hold it. `provider_fulfillments` is one parcel of any provider: it has no place for the units of a part of an order, for a return or an
 * exchange that follows, nor for the number the company is asked by after a lost answer. The `oto_*` tables belong to the accounts of OTO, which are not those of
 * `carrier_accounts`. Places, products and stock are what one account of one company told on one day, and a statement is that company's own claim beside our figures.
 */
return new class extends Migration
{
    /** The last one made is the last in this list: `EntrustedSchema` asks for it. */
    public function up(): void
    {
        if (!Schema::hasTable('entrusted_parcels')) {
            Schema::create('entrusted_parcels', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('provider_fulfillment_id')->unique();
                $table->unsignedBigInteger('order_id')->index();
                $table->unsignedBigInteger('carrier_account_id');
                $table->string('service', 16);
                $table->string('our_number', 120);
                $table->string('state', 12)->default('none');
                $table->string('remote_id', 120)->nullable();
                $table->string('remote_code', 80)->nullable();
                $table->string('leaves_from', 120)->nullable();
                $table->string('place_identity', 120)->nullable();
                $table->json('place_fields');
                $table->string('size_word', 24)->nullable();
                $table->decimal('weight_kg', 10, 3)->nullable();
                $table->decimal('length_cm', 10, 2)->nullable();
                $table->decimal('width_cm', 10, 2)->nullable();
                $table->decimal('height_cm', 10, 2)->nullable();
                $table->decimal('chargeable_kg', 10, 3)->nullable();
                $table->boolean('may_be_opened')->nullable();
                $table->string('courier_note', 255)->nullable();
                $table->string('own_courier_code', 60)->nullable();
                $table->string('own_waybill', 120)->nullable();
                $table->string('carrier_name', 120)->nullable();
                $table->string('status_word', 160)->nullable();
                $table->timestamp('status_read_at')->nullable();
                $table->decimal('carrier_fee', 14, 3)->nullable();
                $table->timestamp('label_read_at')->nullable();
                $table->unsignedBigInteger('made_by')->nullable();
                $table->timestamps();
                $table->unique(['carrier_account_id', 'our_number'], 'entrusted_parcels_number_once');
                $table->index(['carrier_account_id', 'remote_id'], 'entrusted_parcels_remote');
            });
        }
        if (!Schema::hasTable('entrusted_parcel_units')) {
            Schema::create('entrusted_parcel_units', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('provider_fulfillment_id');
                $table->unsignedBigInteger('order_id')->index();
                $table->unsignedBigInteger('order_detail_id')->index();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->unsignedInteger('quantity');
                $table->string('sku', 191);
                $table->string('company_sku', 191)->nullable();
                $table->string('title', 255);
                $table->decimal('line_total', 14, 3)->default(0);
                $table->timestamps();
                $table->unique(['provider_fulfillment_id', 'order_detail_id'], 'entrusted_parcel_units_once');
            });
        }
        if (!Schema::hasTable('entrusted_errands')) {
            Schema::create('entrusted_errands', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('carrier_account_id');
                $table->unsignedBigInteger('order_id')->index();
                $table->unsignedBigInteger('provider_fulfillment_id')->index();
                $table->string('kind', 16);
                $table->string('our_number', 120);
                $table->string('state', 12)->default('asked');
                $table->string('reason', 40)->nullable();
                $table->decimal('cash', 14, 3)->default(0);
                $table->char('currency', 3);
                $table->string('remote_id', 120)->nullable();
                $table->string('tracking_number', 120)->nullable();
                $table->string('status_word', 160)->nullable();
                $table->string('status', 24)->nullable();
                $table->timestamp('status_read_at')->nullable();
                $table->string('last_error', 255)->nullable();
                $table->unsignedBigInteger('made_by')->nullable();
                $table->timestamps();
                $table->unique(['carrier_account_id', 'our_number'], 'entrusted_errands_number_once');
                $table->index(['state', 'updated_at'], 'entrusted_errands_open');
            });
        }
        if (!Schema::hasTable('entrusted_errand_units')) {
            Schema::create('entrusted_errand_units', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('entrusted_errand_id');
                $table->unsignedBigInteger('order_detail_id')->nullable();
                $table->boolean('goes_back');
                $table->string('sku', 191);
                $table->unsignedInteger('quantity');
                $table->timestamps();
                $table->index(['entrusted_errand_id', 'order_detail_id'], 'entrusted_errand_units_of');
            });
        }
        if (!Schema::hasTable('entrusted_goods')) {
            Schema::create('entrusted_goods', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('carrier_account_id');
                $table->unsignedBigInteger('product_id');
                $table->string('variant_key', 150)->default('');
                $table->string('company_sku', 191);
                $table->string('company_title', 255)->nullable();
                $table->string('state', 12)->default('proposed');
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();
                $table->unique(['carrier_account_id', 'product_id', 'variant_key'], 'entrusted_goods_ours_once');
                $table->unique(['carrier_account_id', 'company_sku'], 'entrusted_goods_theirs_once');
            });
        }
        // A kind of stock the company does not tell of is empty, which is not the same as none.
        if (!Schema::hasTable('entrusted_stock')) {
            Schema::create('entrusted_stock', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('carrier_account_id');
                $table->string('company_sku', 191);
                $table->string('warehouse_code', 80)->default('');
                $table->integer('on_hand')->nullable();
                $table->integer('available')->nullable();
                $table->integer('reserved')->nullable();
                $table->integer('damaged')->nullable();
                $table->integer('held')->nullable();
                $table->integer('under_inspection')->nullable();
                $table->dateTime('read_at');
                $table->timestamps();
                $table->unique(['carrier_account_id', 'company_sku', 'warehouse_code'], 'entrusted_stock_once');
            });
        }
        if (!Schema::hasTable('entrusted_places')) {
            Schema::create('entrusted_places', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('carrier_account_id');
                $table->string('service', 16);
                $table->char('country', 2);
                $table->string('identity', 120);
                $table->string('parent_identity', 120);
                $table->string('place_en', 160)->default('');
                $table->string('place_ar', 160)->default('');
                $table->string('parent_en', 160)->default('');
                $table->string('parent_ar', 160)->default('');
                $table->json('fields');
                $table->boolean('takes_delivery')->nullable();
                $table->boolean('takes_pickup')->nullable();
                $table->timestamp('seen_at')->nullable();
                $table->timestamp('missing_since')->nullable();
                $table->timestamps();
                $table->unique(['carrier_account_id', 'service', 'identity'], 'entrusted_places_once');
            });
        }
        if (!Schema::hasTable('entrusted_notices')) {
            Schema::create('entrusted_notices', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('carrier_account_id');
                $table->char('dedupe_key', 64);
                $table->string('remote_reference', 120);
                $table->string('status_word', 160)->nullable();
                $table->timestamp('happened_at')->nullable();
                $table->string('outcome', 40)->nullable();
                $table->unsignedTinyInteger('tries')->default(0);
                $table->timestamp('handled_at')->nullable()->index();
                $table->timestamps();
                $table->unique(['carrier_account_id', 'dedupe_key'], 'entrusted_notices_once');
            });
        }
        if (!Schema::hasTable('entrusted_pickups')) {
            Schema::create('entrusted_pickups', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('carrier_account_id');
                $table->string('leaves_from', 120);
                $table->date('wanted_on');
                $table->unsignedInteger('parcels')->default(1);
                $table->string('state', 12)->default('asked');
                $table->string('remote_id', 120)->nullable();
                $table->string('status_word', 160)->nullable();
                $table->string('last_error', 255)->nullable();
                $table->unsignedBigInteger('made_by')->nullable();
                $table->timestamps();
                $table->index(['carrier_account_id', 'leaves_from', 'wanted_on'], 'entrusted_pickups_of_a_day');
            });
        }
        if (!Schema::hasTable('entrusted_money_lines')) {
            Schema::create('entrusted_money_lines', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('carrier_account_id');
                $table->char('line_key', 64);
                $table->string('statement_number', 80);
                $table->string('kind', 16);
                $table->string('parcel_reference', 120)->nullable();
                $table->unsignedBigInteger('provider_fulfillment_id')->nullable()->index();
                $table->decimal('amount', 14, 3);
                $table->decimal('told', 14, 3)->nullable();
                $table->char('currency', 3);
                $table->date('happened_on');
                $table->unsignedBigInteger('made_by')->nullable();
                $table->timestamps();
                $table->unique(['carrier_account_id', 'line_key'], 'entrusted_money_lines_once');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('entrusted_money_lines');
        Schema::dropIfExists('entrusted_pickups');
        Schema::dropIfExists('entrusted_notices');
        Schema::dropIfExists('entrusted_places');
        Schema::dropIfExists('entrusted_stock');
        Schema::dropIfExists('entrusted_goods');
        Schema::dropIfExists('entrusted_errand_units');
        Schema::dropIfExists('entrusted_errands');
        Schema::dropIfExists('entrusted_parcel_units');
        Schema::dropIfExists('entrusted_parcels');
    }
};
