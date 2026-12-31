<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The card that joins the products of several sellers who sell one article. A product stays its seller's own: nothing of it moves here, so taking these tables
 * away takes nothing from a product, an order or a review. `products` has no place for it, because a product says what one seller sells and a card who sells the same.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('product_cards')) {
            Schema::create('product_cards', static function (Blueprint $table): void {
                $table->id();
                $table->string('storefront_country', 8)->index();
                $table->string('name');
                $table->unsignedBigInteger('brand_id')->nullable();
                $table->unsignedBigInteger('category_id')->nullable();
                $table->string('barcode', 64)->nullable()->index();
                // The product whose pictures and variants the card shows.
                $table->unsignedBigInteger('pictured_by')->nullable();
                $table->json('variants')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('product_card_offers')) {
            Schema::create('product_card_offers', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_card_id');
                $table->unsignedBigInteger('product_id')->unique('product_card_offers_product_unique');
                // 0 is the shop itself.
                $table->unsignedBigInteger('seller_id')->default(0);
                $table->json('variants')->nullable();
                // Its place by the rule of the shop, 1 being the first, and what it was worked out from.
                $table->unsignedInteger('place')->default(0);
                $table->decimal('price', 24, 8)->default(0);
                $table->decimal('delivery', 24, 8)->default(0);
                $table->decimal('rating', 4, 2)->default(0);
                $table->unsignedBigInteger('joined_by')->nullable();
                $table->timestamps();

                $table->unique(['product_card_id', 'seller_id'], 'product_card_offers_seller_unique');
            });
        }

        if (!Schema::hasTable('product_card_requests')) {
            Schema::create('product_card_requests', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id')->index();
                $table->unsignedBigInteger('with_product_id')->index();
                // Nobody where an equal barcode asked.
                $table->unsignedBigInteger('seller_id')->nullable()->index();
                $table->string('status', 12)->default('waiting');
                $table->string('reason', 500)->nullable();
                // Holds the pair while it waits, so two people asking at once leave one request.
                $table->string('waits_as', 48)->nullable()->unique('product_card_requests_waits_unique');
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'id'], 'product_card_requests_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_card_requests');
        Schema::dropIfExists('product_card_offers');
        Schema::dropIfExists('product_cards');
    }
};
