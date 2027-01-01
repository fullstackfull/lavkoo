<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The groups of customers who buy at prices of their own, who is in one or asks to be, what each group pays for a product, and the rule a line of an order was sold by. No table
 * there is says any of it: a product holds one price for everybody, and an order line holds what was taken off and not why. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('wholesale_groups')) {
            Schema::create('wholesale_groups', static function (Blueprint $table): void {
                $table->id();
                $table->string('name', 120);
                $table->string('storefront_country', 8)->nullable()->index('wholesale_groups_country_idx');
                $table->boolean('is_active')->default(true);
                $table->decimal('percent', 5, 2)->default(0);
                // In the unit the prices of the shop are stored in.
                $table->decimal('minimum_order', 24, 8)->default(0);
                $table->string('note', 500)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wholesale_members')) {
            Schema::create('wholesale_members', static function (Blueprint $table): void {
                $table->id();
                // One row for a customer, so that nobody is in two groups.
                $table->unsignedBigInteger('user_id')->unique('wholesale_members_user_unique');
                $table->unsignedBigInteger('group_id')->index('wholesale_members_group_idx');
                $table->string('business_name', 191)->nullable();
                $table->string('business_number', 64)->nullable();
                $table->unsignedBigInteger('added_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('wholesale_requests')) {
            Schema::create('wholesale_requests', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('user_id')->index('wholesale_requests_user_idx');
                // The customer while the request waits and nothing afterwards, so that one customer has one request waiting.
                $table->unsignedBigInteger('waiting_for')->nullable()->unique('wholesale_requests_waiting_unique');
                $table->string('storefront_country', 8)->nullable()->index('wholesale_requests_country_idx');
                $table->string('business_name', 191);
                $table->string('business_number', 64);
                $table->string('note', 500)->nullable();
                $table->string('status', 16)->default('waiting');
                $table->unsignedBigInteger('group_id')->nullable();
                $table->string('answer', 500)->nullable();
                $table->unsignedBigInteger('answered_by')->nullable();
                $table->timestamp('answered_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'id'], 'wholesale_requests_status_idx');
            });
        }

        if (!Schema::hasTable('wholesale_prices')) {
            Schema::create('wholesale_prices', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('group_id');
                $table->unsignedBigInteger('product_id')->index('wholesale_prices_product_idx');
                // Who set it: nobody for the administration, and the seller for their own product.
                $table->unsignedBigInteger('seller_id')->nullable()->index('wholesale_prices_seller_idx');
                $table->string('variant', 191)->default('');
                $table->unsignedInteger('from_quantity')->default(1);
                $table->decimal('price', 24, 8);
                $table->timestamps();

                $table->unique(['group_id', 'product_id', 'variant', 'from_quantity'], 'wholesale_prices_rule_unique');
            });
        }

        if (!Schema::hasTable('wholesale_order_lines')) {
            Schema::create('wholesale_order_lines', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_details_id')->unique('wholesale_order_lines_line_unique');
                $table->unsignedBigInteger('order_id')->index('wholesale_order_lines_order_idx');
                $table->unsignedBigInteger('group_id')->index('wholesale_order_lines_group_idx');
                $table->string('group_name', 120);
                $table->string('rule', 16);
                $table->unsignedBigInteger('price_id')->nullable();
                $table->unsignedInteger('from_quantity')->default(1);
                $table->decimal('percent', 5, 2)->nullable();
                $table->decimal('list_price', 24, 8);
                $table->decimal('public_price', 24, 8);
                $table->decimal('paid_price', 24, 8);
                $table->boolean('takes_coupons')->default(false);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (['wholesale_order_lines', 'wholesale_prices', 'wholesale_requests', 'wholesale_members', 'wholesale_groups'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
