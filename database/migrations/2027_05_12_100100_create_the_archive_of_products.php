<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Products that were deleted after they had been sold: the row and its words as they were, so that a past order keeps its picture and the product can come back.
 *
 * **Additive.** One new table, empty.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('archived_products')) {
            Schema::create('archived_products', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id')->unique();
                $table->unsignedBigInteger('seller_id')->nullable()->index();
                $table->char('storefront_country', 2)->nullable()->index();
                $table->string('name', 191)->nullable();
                $table->string('code', 191)->nullable();
                $table->longText('row');
                $table->longText('words');
                $table->string('by_name', 120)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('archived_products');
    }
};
