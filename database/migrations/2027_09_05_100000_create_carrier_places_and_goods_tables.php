<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where the goods of a shop stand at a shipping company, who owns the count of them, what the company calls them, and what was asked of it.
 *
 * The balances themselves are kept where every balance of a place is kept (`inventory_location_balances`), and the units promised to orders where every
 * promise is (`inventory_reservations`): a place of a carrier is an `inventory_locations` row like any other.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('carrier_desks')) {
            Schema::create('carrier_desks', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 32);
                $table->string('account_key', 20)->default('');
                foreach (['matches_goods', 'makes_goods', 'reads_stock', 'writes_stock', 'sends_goods_in', 'packs', 'offers_pickup', 'reads_money', 'books_costs'] as $switch) {
                    $table->boolean($switch)->default(false);
                }
                // Whether the account has the module of a warehouse: null until the company itself answered.
                $table->boolean('has_a_warehouse_system')->nullable();
                $table->timestamp('warehouse_system_asked_at')->nullable();
                $table->timestamp('goods_listed_at')->nullable();
                $table->string('owner', 16)->default('shop');
                $table->string('money_currency', 3)->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_key'], 'carrier_desks_account_unique');
            });
        }

        if (!Schema::hasTable('carrier_places')) {
            Schema::create('carrier_places', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 32);
                $table->string('account_key', 20)->default('');
                $table->string('place_code', 100);
                $table->string('name', 160);
                $table->string('pattern', 32);
                $table->string('owner', 16)->nullable();
                $table->unsignedBigInteger('warehouse_id')->nullable()->index();
                $table->unsignedBigInteger('inventory_location_id')->nullable()->index();
                $table->string('contract_with', 160)->nullable();
                $table->string('contract_number', 100)->nullable();
                $table->date('contract_from')->nullable();
                $table->date('contract_until')->nullable();
                $table->string('contract_proof', 500)->nullable();
                $table->timestamp('contract_proved_at')->nullable();
                $table->unsignedBigInteger('contract_proved_by')->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_key', 'place_code'], 'carrier_places_code_unique');
            });
        }

        if (!Schema::hasTable('carrier_place_owners')) {
            Schema::create('carrier_place_owners', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('carrier_place_id');
                $table->unsignedBigInteger('product_id')->index();
                $table->string('variant_key', 150)->default('');
                $table->string('owner', 16);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['carrier_place_id', 'product_id', 'variant_key'], 'carrier_place_owners_unique');
            });
        }

        if (!Schema::hasTable('carrier_listed_goods')) {
            Schema::create('carrier_listed_goods', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 32);
                $table->string('account_key', 20)->default('');
                $table->string('sku', 150);
                $table->string('name', 255)->nullable();
                $table->string('barcode', 100)->nullable()->index();
                $table->string('external_key', 100)->nullable();
                $table->timestamp('seen_at')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_key', 'sku'], 'carrier_listed_goods_sku_unique');
            });
        }

        if (!Schema::hasTable('carrier_goods')) {
            Schema::create('carrier_goods', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 32);
                $table->string('account_key', 20)->default('');
                $table->unsignedBigInteger('product_id')->index();
                $table->string('variant_key', 150)->default('');
                $table->string('sku', 150);
                $table->string('barcode', 100)->nullable();
                $table->string('external_key', 100)->nullable();
                $table->string('state', 16);
                $table->string('found_by', 16)->nullable();
                // The sku once it is certain, null before: two things of the shop never share one thing of the carrier.
                $table->string('sku_in_force', 150)->nullable();
                $table->string('answer', 500)->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_key', 'product_id', 'variant_key'], 'carrier_goods_thing_unique');
                $table->unique(['provider', 'account_key', 'sku_in_force'], 'carrier_goods_sku_unique');
            });
        }

        if (!Schema::hasTable('packing_units')) {
            Schema::create('packing_units', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->string('variant_key', 150)->default('');
                $table->string('name', 100);
                $table->unsignedInteger('units');
                $table->string('barcode', 100)->nullable()->unique();
                $table->decimal('weight_kg', 10, 3)->nullable();
                foreach (['length_cm', 'width_cm', 'height_cm'] as $side) {
                    $table->decimal($side, 8, 2)->nullable();
                }
                $table->timestamps();
                $table->unique(['product_id', 'variant_key', 'name'], 'packing_units_name_unique');
            });
        }

        if (!Schema::hasTable('carrier_boxes')) {
            Schema::create('carrier_boxes', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 32);
                $table->string('account_key', 20)->default('');
                $table->string('name', 100);
                foreach (['length_cm', 'width_cm', 'height_cm'] as $side) {
                    $table->decimal($side, 8, 2);
                }
                $table->string('state', 16);
                $table->string('answer', 500)->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_key', 'name'], 'carrier_boxes_name_unique');
            });
        }

        if (!Schema::hasTable('carrier_stock_readings')) {
            Schema::create('carrier_stock_readings', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 32);
                $table->string('account_key', 20)->default('');
                // '' where the company named no place: such a row belongs to no place and is never given one.
                $table->string('place_code', 100)->default('');
                $table->string('scope', 16);
                $table->string('sku', 150);
                $table->integer('on_hand')->nullable();
                $table->integer('forecasted')->nullable();
                $table->timestamp('read_at', 3)->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_key', 'scope', 'place_code', 'sku'], 'carrier_stock_readings_unique');
            });
        }

        if (!Schema::hasTable('carrier_stock_writes')) {
            Schema::create('carrier_stock_writes', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('carrier_place_id');
                $table->unsignedBigInteger('product_id')->index();
                $table->string('variant_key', 150)->default('');
                $table->string('sku', 150);
                $table->integer('units');
                $table->integer('units_before')->nullable();
                $table->string('state', 16)->index();
                // One open change for one thing in one place: set while its answer is waited for or unknown, null once it is settled.
                $table->string('open_key', 191)->nullable()->unique();
                $table->string('transaction_id', 100)->nullable();
                $table->string('answer', 500)->nullable();
                $table->timestamp('sent_at', 3)->nullable();
                $table->timestamp('settled_at')->nullable();
                $table->unsignedBigInteger('asked_by')->nullable();
                $table->timestamps();
                $table->index(['carrier_place_id', 'product_id', 'variant_key'], 'carrier_stock_writes_thing_idx');
            });
        }

        if (!Schema::hasTable('carrier_goods_sent')) {
            Schema::create('carrier_goods_sent', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('carrier_place_id')->index();
                $table->string('direction', 16);
                $table->string('reference', 60)->unique();
                $table->string('waybill', 100)->nullable();
                $table->date('expected_on')->nullable();
                $table->string('note', 500)->nullable();
                $table->string('state', 16)->index();
                $table->string('external_key', 100)->nullable();
                $table->string('answer', 500)->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->unsignedBigInteger('asked_by')->nullable();
                $table->unsignedBigInteger('closed_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('carrier_goods_sent_lines')) {
            Schema::create('carrier_goods_sent_lines', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('carrier_goods_sent_id');
                $table->unsignedBigInteger('product_id')->index();
                $table->string('variant_key', 150)->default('');
                $table->string('sku', 150);
                $table->unsignedInteger('units');
                $table->unsignedInteger('units_arrived')->nullable();
                $table->unsignedInteger('units_unfit')->nullable();
                $table->string('batch_number', 100)->nullable();
                $table->date('expiry_date')->nullable();
                $table->timestamps();
                $table->index('carrier_goods_sent_id', 'carrier_goods_sent_lines_sent_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['carrier_goods_sent_lines', 'carrier_goods_sent', 'carrier_stock_writes', 'carrier_stock_readings', 'carrier_boxes', 'packing_units', 'carrier_goods', 'carrier_listed_goods', 'carrier_place_owners', 'carrier_places', 'carrier_desks'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
