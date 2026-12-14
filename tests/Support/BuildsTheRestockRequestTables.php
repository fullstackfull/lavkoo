<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The four tables a restock request touches, in production's own types.
 *
 * `restock_products` holds one row per product and variant, `restock_product_customers` one row per customer who asked for it, and
 * `Web\CartController::addProductRestockRequest()` ends by refreshing the session through `CustomerManager::updateCustomerSessionData()`,
 * which reads `product_compares` and `wishlists` -- so a test that drives the website's half needs all four or it fails on the last line
 * rather than the one it is about.
 *
 * Production declares the two restock keys and `customer_id` as a four-byte `integer`
 * (`2024_10_01_131352_create_restock_products_table.php`, `2024_10_01_132315_create_restock_product_customers_table.php`), and
 * `customer_id` is the one of the three it leaves nullable -- which is what let a caller who was signed in to nothing file a request
 * naming nobody. The shape is declared here once so a second test of the same tables cannot drift from it.
 */
trait BuildsTheRestockRequestTables
{
    protected function buildTheRestockRequestTables(): void
    {
        foreach (['restock_products', 'restock_product_customers', 'product_compares', 'wishlists'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('restock_products', function (Blueprint $table) {
            $table->id();
            $table->integer('product_id');
            $table->string('variant')->nullable();
            $table->timestamps();
        });

        Schema::create('restock_product_customers', function (Blueprint $table) {
            $table->id();
            $table->integer('restock_product_id');
            $table->integer('customer_id')->nullable();
            $table->string('variant')->nullable();
            $table->timestamps();
        });

        Schema::create('product_compares', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->timestamps();
        });

        Schema::create('wishlists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->timestamps();
        });
    }
}
