<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who pays for a discount: what a shop agreed to, what each party bore of every order, and what each got back on a refund.
 *
 * `discount_agreements` is a list of decisions and is only added to: a shop that agrees, refuses or ends an agreement writes a row, and the last row on the same
 * terms is the answer. `order_discount_shares` holds the discount of a coupon or a set on one order line, divided when the order was placed; an edit writes new
 * rows and says when the old ones stopped counting. `order_discount_returns` holds what a refund took back of each of them.
 *
 * Every row that exists stays as it is: an order placed before this has none of these rows and is read as it always was.
 */
return new class extends Migration {
    private const COUPONS = 'coupons';

    private const SHARE_OF_THE_SHOP = 'shop_share_percent';

    public function up(): void
    {
        $this->createTheAgreements();
        $this->createTheSharesOfAnOrder();
        $this->createTheReturns();

        if (Schema::hasTable(self::COUPONS) && !Schema::hasColumn(self::COUPONS, self::SHARE_OF_THE_SHOP)) {
            Schema::table(self::COUPONS, fn (Blueprint $table) => $table->decimal(self::SHARE_OF_THE_SHOP, 5, 2)->nullable());
        }
    }

    private function createTheAgreements(): void
    {
        if (Schema::hasTable('discount_agreements')) {
            return;
        }

        Schema::create('discount_agreements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->string('source', 20);
            $table->string('reference', 191)->nullable();
            $table->char('terms_hash', 64);
            $table->json('terms');
            $table->string('who_pays', 20);
            $table->decimal('shop_percent', 5, 2);
            $table->string('decision', 20);
            $table->string('decided_by_type', 20);
            $table->unsignedBigInteger('decided_by_id')->nullable();
            $table->string('decided_by_name', 191)->nullable();
            $table->string('decided_through', 20);
            $table->timestamps();

            $table->index(['seller_id', 'terms_hash'], 'discount_agreements_of_a_shop_index');
            $table->index(['terms_hash', 'seller_id'], 'discount_agreements_on_terms_index');
        });
    }

    private function createTheSharesOfAnOrder(): void
    {
        if (Schema::hasTable('order_discount_shares')) {
            return;
        }

        Schema::create('order_discount_shares', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_details_id')->index();
            $table->unsignedBigInteger('seller_id')->nullable()->index();
            $table->string('seller_is', 20);
            $table->string('source', 20);
            $table->string('reference', 191)->nullable();
            // A free delivery is a discount of the shipping, and leaves the goods and their commission as they are.
            $table->string('taken_off', 20)->default('goods');
            // What the offer asked for, beside what was applied: a shop that had not agreed bears nothing.
            $table->string('asked_who_pays', 20);
            $table->string('who_pays', 20);
            $table->decimal('shop_percent', 5, 2);
            $table->unsignedBigInteger('agreement_id')->nullable();
            // Twelve decimals, like the discount of an order line they are the parts of.
            $table->decimal('discount', 24, 12);
            $table->decimal('platform_amount', 24, 12);
            $table->decimal('shop_amount', 24, 12);
            $table->string('currency_code', 20)->nullable();
            $table->timestamp('replaced_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'replaced_at'], 'order_discount_shares_of_an_order_index');
        });
    }

    private function createTheReturns(): void
    {
        if (Schema::hasTable('order_discount_returns')) {
            return;
        }

        Schema::create('order_discount_returns', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('refund_request_id');
            $table->unsignedBigInteger('order_discount_share_id')->index();
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('order_details_id');
            $table->decimal('platform_amount', 24, 12);
            $table->decimal('shop_amount', 24, 12);
            $table->timestamps();

            $table->unique(['refund_request_id', 'order_discount_share_id'], 'order_discount_returns_once_unique');
        });
    }

    /** What a shop agreed to and what an order was settled by are written nowhere else. */
    public function down(): void
    {
        foreach (['order_discount_returns', 'order_discount_shares', 'discount_agreements'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("The table {$table} holds what a discount was settled by. Rolling back would forget it.");
            }
            Schema::dropIfExists($table);
        }

        if (Schema::hasColumn(self::COUPONS, self::SHARE_OF_THE_SHOP)) {
            Schema::table(self::COUPONS, fn (Blueprint $table) => $table->dropColumn(self::SHARE_OF_THE_SHOP));
        }
    }
};
