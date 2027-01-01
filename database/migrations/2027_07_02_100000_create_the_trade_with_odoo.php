<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the trade with Odoo keeps beside the links of the engine: what waits for a person, units, packs with their barcodes, and the rules of price lists. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('odoo_trade_questions')) {
            Schema::create('odoo_trade_questions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->string('domain', 32);
                $table->string('kind', 16);
                $table->string('model', 64)->default('');
                $table->unsignedBigInteger('remote_id')->default(0);
                $table->string('local_type', 32)->default('');
                $table->string('local_id', 32)->default('');
                $table->string('local_line', 191)->default('');
                $table->string('label', 191)->default('');
                $table->string('reason', 64);
                $table->json('details')->nullable();
                $table->char('fingerprint', 40);
                $table->string('state', 16)->default('open');
                $table->json('decision')->nullable();
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();
                $table->unique(['scope_id', 'kind', 'model', 'remote_id', 'local_type', 'local_id', 'local_line'], 'odoo_trade_questions_once');
                $table->index(['state', 'scope_id', 'domain'], 'odoo_trade_questions_waiting');
            });
        }
        if (!Schema::hasTable('odoo_trade_units')) {
            Schema::create('odoo_trade_units', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->unsignedBigInteger('remote_id');
                $table->string('name', 191);
                $table->string('family', 64);
                // One of this unit is `numerator / denominator` of the unit its family is measured by. Two figures, for a third of a box has no decimal.
                $table->decimal('numerator', 30, 12);
                $table->decimal('denominator', 30, 12);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['scope_id', 'remote_id'], 'odoo_trade_units_once');
            });
        }
        if (!Schema::hasTable('odoo_trade_packs')) {
            Schema::create('odoo_trade_packs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->string('model', 64);
                $table->unsignedBigInteger('remote_id');
                $table->unsignedBigInteger('product_id');
                $table->string('line', 191)->default('');
                $table->string('name', 191)->default('');
                $table->string('barcode', 64)->nullable();
                $table->decimal('quantity', 24, 6);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['scope_id', 'model', 'remote_id'], 'odoo_trade_packs_once');
                $table->index(['scope_id', 'barcode'], 'odoo_trade_packs_barcode');
                $table->index(['product_id', 'line'], 'odoo_trade_packs_product');
            });
        }
        if (!Schema::hasTable('odoo_trade_price_rules')) {
            Schema::create('odoo_trade_price_rules', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->unsignedBigInteger('remote_id');
                $table->unsignedBigInteger('pricelist_id');
                $table->string('storefront_country', 8)->default('');
                $table->string('currency', 8);
                $table->unsignedBigInteger('product_id')->nullable();
                // Null is every variant of the product, and empty the product that has none.
                $table->string('line', 191)->nullable();
                $table->decimal('from_quantity', 24, 6)->default(0);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->decimal('price', 24, 6)->nullable();
                $table->string('use', 16);
                $table->string('reason', 64)->nullable();
                $table->timestamps();
                $table->unique(['scope_id', 'remote_id'], 'odoo_trade_price_rules_once');
                $table->index(['product_id', 'use'], 'odoo_trade_price_rules_product');
                $table->index(['use', 'starts_at', 'ends_at'], 'odoo_trade_price_rules_due');
            });
        }
    }

    public function down(): void
    {
        foreach (['odoo_trade_price_rules', 'odoo_trade_packs', 'odoo_trade_units', 'odoo_trade_questions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
