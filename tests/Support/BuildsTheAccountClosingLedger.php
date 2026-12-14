<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The rows the seller API reads before it closes an account, on top of the seller, the wallet, the shop and the orders of
 * BuildsSellerSchema: the commission ledger, the couriers of the shop with their wallets, and the coupons the closing takes with it.
 *
 * `buildSellerSchema` empties the test database first (`RefusesToTouchALiveDatabase::startFromAnEmptyTestDatabase`, which refuses a
 * database whose name does not say it is a test one), so nothing here drops a table of its own. Every figure is `decimal(40,20)`, the
 * precision `2026_05_07_000001_update_all_decimal_columns_to_40_20` left on these tables.
 */
trait BuildsTheAccountClosingLedger
{
    use BuildsSellerSchema;

    protected function buildTheAccountClosingLedger(): void
    {
        $this->buildSellerSchema();

        Schema::create('order_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('shop_id')->nullable();
            $table->unsignedBigInteger('order_id');
            $table->decimal('order_amount', 40, 20)->default(0);
            $table->decimal('seller_amount', 40, 20)->default(0);
            $table->decimal('admin_commission', 40, 20)->default(0);
            $table->string('received_by')->default('admin');
            $table->string('status')->nullable();
            $table->decimal('delivery_charge', 40, 20)->default(0);
            $table->decimal('tax', 40, 20)->default(0);
            $table->string('seller_is')->nullable();
            $table->timestamps();
        });

        Schema::create('coupons', static function (Blueprint $table): void {
            $table->id();
            $table->string('added_by')->default('admin');
            $table->string('coupon_type')->nullable();
            $table->string('coupon_bearer')->default('inhouse');
            $table->bigInteger('seller_id')->nullable();
            $table->bigInteger('customer_id')->nullable();
            $table->string('title')->nullable();
            $table->string('code')->nullable();
            $table->date('start_date')->nullable();
            $table->date('expire_date')->nullable();
            $table->decimal('min_purchase', 40, 20)->default(0);
            $table->decimal('max_discount', 40, 20)->default(0);
            $table->decimal('discount', 40, 20)->default(0);
            $table->string('discount_type')->default('percentage');
            $table->boolean('status')->default(true);
            $table->integer('limit')->nullable();
            $table->timestamps();
        });

        Schema::create('delivery_men', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 20);
            $table->string('password', 100)->default('');
            $table->string('auth_token')->default('');
            $table->boolean('is_active')->default(1);
            $table->timestamps();
        });

        Schema::create('deliveryman_wallets', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('delivery_man_id');
            $table->decimal('current_balance', 40, 20)->default(0);
            $table->decimal('cash_in_hand', 40, 20)->default(0);
            $table->decimal('pending_withdraw', 40, 20)->default(0);
            $table->decimal('total_withdraw', 40, 20)->default(0);
            $table->timestamps();
        });
    }
}
