<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The order GROUP a gateway refund belongs to (D2-15, open financial decision 7, option 7A).
 *
 * `myfatoorah_refunds.order_id` is a single column and a multi-vendor basket is one order PER VENDOR under one
 * `orders.order_group_id`, so a refund of such a payment could name no order at all: naming one of three would file it against an
 * arbitrary vendor's sale, and a wrong link on a refund is worse than none. That was the safe default and not the answer, because the
 * row somebody reads a year later to answer "was this customer paid back, and for what" could not answer it.
 *
 * The owner delegated the open decisions on 2026-12-20 and 7A was taken: record the GROUP. This column is additive and nullable, so
 * every row that exists keeps exactly what it says and nothing is back-filled.
 *
 * It mirrors `orders.order_group_id`, which is a `string` with the default `def-order-group`
 * (`2021_10_04_153201_add_col_to_order_table.php`) -- NOT an integer, and that default is the reason
 * `App\Services\Refund\GatewayRefundLink` refuses to record it: a placeholder every order carries names no purchase, so writing it
 * here would be a link that looks like one and is not.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('myfatoorah_refunds') || Schema::hasColumn('myfatoorah_refunds', 'order_group_id')) {
            return;
        }

        Schema::table('myfatoorah_refunds', function (Blueprint $table): void {
            $table->string('order_group_id')->nullable()->index()->after('order_id');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('myfatoorah_refunds') || !Schema::hasColumn('myfatoorah_refunds', 'order_group_id')) {
            return;
        }

        Schema::table('myfatoorah_refunds', function (Blueprint $table): void {
            $table->dropColumn('order_group_id');
        });
    }
};
