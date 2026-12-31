<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who keeps the balance of a shelf and each stage of a sale, and what was told and heard of it. The figures themselves stay where they are: `inventory_location_balances`. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('odoo_stock_places')) {
            Schema::create('odoo_stock_places', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                // One shelf has one row, so one owner of its balance.
                $table->unsignedBigInteger('location_id')->unique();
                $table->unsignedBigInteger('remote_location_id');
                $table->unsignedBigInteger('remote_unfit_location_id')->nullable();
                $table->unsignedBigInteger('remote_delivery_type_id')->nullable();
                $table->unsignedBigInteger('remote_receipt_type_id')->nullable();
                $table->unsignedBigInteger('remote_customer_location_id')->nullable();
                $table->string('balance_owner', 16)->default('undecided');
                $table->string('hold_owner', 16)->default('undecided');
                $table->string('shipping_owner', 16)->default('undecided');
                $table->string('receiving_owner', 16)->default('undecided');
                $table->string('sharing', 16)->default('own_location');
                $table->string('when_silent', 16)->default('refuse');
                $table->unsignedInteger('silent_margin')->default(0);
                $table->unsignedInteger('longest_age_minutes')->nullable();
                $table->unsignedInteger('shelf_life_days')->default(0);
                // What the shelf was counted by before Odoo, so that closing the place gives it back.
                $table->string('counted_by_before', 16)->nullable();
                $table->timestamp('opened_at')->nullable();
                // Orders placed before the opening whose units were still on the shelf.
                $table->text('orders_at_opening')->nullable();
                $table->timestamps();

                $table->unique(['scope_id', 'remote_location_id'], 'odoo_places_scope_remote_unique');
            });
        }

        if (!Schema::hasTable('odoo_counted_units')) {
            Schema::create('odoo_counted_units', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('place_id')->nullable();
                $table->unsignedBigInteger('product_id');
                $table->string('variant_key', 191)->default('');
                $table->string('sale_type', 24);
                $table->unsignedBigInteger('sale_id');
                $table->unsignedInteger('units');
                // The goods have left Odoo's shelf, so the line is never asked about again.
                $table->boolean('has_left')->default(false);
                $table->timestamps();

                $table->unique(['place_id', 'product_id', 'variant_key', 'sale_type', 'sale_id'], 'odoo_counted_sale_unique');
                $table->index(['sale_type', 'sale_id'], 'odoo_counted_sale_idx');
            });
        }

        if (!Schema::hasTable('odoo_deliveries')) {
            Schema::create('odoo_deliveries', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->unsignedBigInteger('remote_id');
                $table->string('sale_type', 24)->nullable();
                $table->unsignedBigInteger('sale_id')->nullable();
                $table->unsignedBigInteger('return_shipment_id')->nullable()->index();
                $table->string('way', 8);
                $table->string('number', 100)->nullable();
                $table->unsignedBigInteger('backorder_of')->nullable();
                $table->unsignedBigInteger('return_of')->nullable();
                $table->string('state', 16);
                $table->string('carrier', 120)->nullable();
                $table->string('tracking_number', 120)->nullable();
                $table->text('lines')->nullable();
                $table->timestamp('done_at')->nullable();
                $table->timestamps();

                $table->unique(['scope_id', 'remote_id'], 'odoo_deliveries_scope_remote_unique');
                $table->index(['sale_type', 'sale_id'], 'odoo_deliveries_sale_idx');
            });
        }

        if (!Schema::hasTable('odoo_set_aside')) {
            Schema::create('odoo_set_aside', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->string('subject', 191);
                $table->string('reason', 64);
                $table->text('facts')->nullable();
                $table->string('state', 16)->default('open');
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();

                $table->unique(['scope_id', 'subject'], 'odoo_set_aside_subject_unique');
                $table->index(['state', 'scope_id'], 'odoo_set_aside_state_idx');
            });
        }

        if (!Schema::hasTable('odoo_stock_holds')) {
            Schema::create('odoo_stock_holds', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->unsignedBigInteger('place_id')->nullable()->index();
                $table->unsignedBigInteger('customer_id');
                $table->boolean('is_guest')->default(false);
                $table->text('lines');
                $table->string('state', 16)->default('asked');
                $table->string('reason', 64)->nullable();
                $table->unsignedBigInteger('remote_id')->nullable();
                // The orders the customer placed with the held units.
                $table->text('orders')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();

                $table->index(['state', 'expires_at'], 'odoo_holds_state_expiry_idx');
                $table->index(['customer_id', 'is_guest', 'state'], 'odoo_holds_shopper_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['odoo_stock_holds', 'odoo_set_aside', 'odoo_deliveries', 'odoo_counted_units', 'odoo_stock_places'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
