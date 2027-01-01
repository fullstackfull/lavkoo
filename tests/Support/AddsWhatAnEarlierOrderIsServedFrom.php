<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The tables a customer's earlier order is shown, returned and asked about from, on top of the checkout world. */
trait AddsWhatAnEarlierOrderIsServedFrom
{
    /** What the pages and the actions of an order that is placed read besides the order itself: the checkout world has no table for them. */
    protected function addWhatAnEarlierOrderIsServedFrom(): void
    {
        Schema::table('order_details', function (Blueprint $table) {
            $table->tinyInteger('is_stock_decreased')->default(1);
            $table->integer('refund_request')->default(0);
            $table->dateTime('refund_started_at')->nullable();
        });
        Schema::table('reviews', function (Blueprint $table) {
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
        });
        Schema::table('products', function (Blueprint $table) {
            $table->text('colors')->nullable();
            $table->text('attributes')->nullable();
        });
        Schema::create('colors', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->timestamps();
        });
        Schema::create('order_delivery_verifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->text('image');
            $table->timestamps();
        });
        Schema::create('refund_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_details_id');
            $table->unsignedBigInteger('customer_id');
            $table->string('status');
            $table->tinyInteger('approved_count')->default(0);
            $table->tinyInteger('denied_count')->default(0);
            $table->decimal('amount', 40, 20)->default(0);
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('order_id');
            $table->longText('refund_reason');
            $table->text('images')->nullable();
            $table->timestamps();
        });
        Schema::create('order_details_rewards', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_details_id');
            $table->string('reward_type')->nullable();
            $table->json('reward_details')->nullable();
            $table->decimal('reward_amount', 40, 20)->default(0);
            $table->tinyInteger('reward_delivered')->default(0);
            $table->timestamps();
        });
        (require database_path('migrations/2026_01_11_211839_create_order_edit_histories_table.php'))->up();
    }
}
