<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Four amounts that stopped at 999,999.99 while every other amount beside them holds twenty digits: the tax inside an order and inside its line, the budget of a coupon and what one use of
 * it took off. A million is an ordinary amount in pounds, and without a strict mode the database wrote 999,999.99 in its place and said nothing.
 *
 * Every value that is there stays what it is. Going back would cut the ones that needed the room, so nothing is taken back.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('orders', 'included_tax_amount')) {
            Schema::table('orders', fn (Blueprint $table) => $table->decimal('included_tax_amount', 40, 20)->nullable()->change());
        }

        if (Schema::hasColumn('order_details', 'included_tax')) {
            Schema::table('order_details', fn (Blueprint $table) => $table->decimal('included_tax', 40, 20)->nullable()->change());
        }

        if (Schema::hasColumn('coupons', 'budget')) {
            Schema::table('coupons', fn (Blueprint $table) => $table->decimal('budget', 40, 20)->nullable()->change());
        }

        if (Schema::hasColumn('coupon_redemptions', 'discount')) {
            Schema::table('coupon_redemptions', fn (Blueprint $table) => $table->decimal('discount', 40, 20)->default(0)->change());
        }
    }

    /** Nothing is taken back: going back to the narrow columns would cut every amount that needed the room. */
    public function down(): void
    {
    }
};
