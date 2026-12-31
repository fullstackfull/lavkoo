<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the people of the shop share and which orders came by it. `profile_links` says whose a short link is and what of the shop it opens; the code itself stays in
 * `analytics_campaigns`, which may be in another database, so no key joins the two. `profile_coupons` says whose an ordinary coupon of the shop is.
 * `profile_order_credits` holds at most one row for an order, written with it. No customer, address, telephone, visitor or IP stands in any of them.
 *
 * **Additive.** Three new tables, empty: nobody has a link, and no order is credited.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('profile_links')) {
            Schema::create('profile_links', static function (Blueprint $table): void {
                $table->id();
                $table->foreignId('profile_id')->constrained('public_profiles')->restrictOnDelete();
                $table->unsignedBigInteger('campaign_id');
                $table->string('code', 24)->unique();
                $table->string('opens', 12);
                $table->unsignedBigInteger('opens_id')->default(0);
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->unique(['profile_id', 'opens', 'opens_id'], 'profile_links_one_for_each_page_unique');
            });
        }

        if (!Schema::hasTable('profile_coupons')) {
            Schema::create('profile_coupons', static function (Blueprint $table): void {
                $table->id();
                $table->foreignId('profile_id')->constrained('public_profiles')->restrictOnDelete();
                $table->unsignedBigInteger('coupon_id')->unique();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        // No key on another table: a row of it is written while an order is, and must wait for nobody who changes a page at that moment.
        if (!Schema::hasTable('profile_order_credits')) {
            Schema::create('profile_order_credits', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id')->unique();
                $table->unsignedBigInteger('profile_id');
                $table->string('basis', 8);
                $table->unsignedBigInteger('link_id')->nullable()->index();
                $table->unsignedBigInteger('coupon_id')->nullable()->index();
                $table->dateTime('touched_at')->nullable();
                $table->unsignedSmallInteger('days');
                $table->timestamp('created_at')->nullable();
                $table->index(['profile_id', 'created_at'], 'profile_order_credits_of_a_time_index');
            });
        }
    }

    /** Whose a link is and who brought an order stands nowhere else, so a table that holds any is not dropped. */
    public function down(): void
    {
        foreach (['profile_order_credits', 'profile_coupons', 'profile_links'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Who brought which orders is kept in {$table}. Rolling this migration back would lose it.");
            }
        }

        Schema::dropIfExists('profile_order_credits');
        Schema::dropIfExists('profile_coupons');
        Schema::dropIfExists('profile_links');
    }
};
