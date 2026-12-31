<?php

namespace Tests\Feature\Security;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsSellerApiWorld;
use Tests\Support\BuildsWhatAHandedOverSaleBooks;

/**
 * The world the seller app's point of sale is driven in: the tables those two routes touch, three products with one owner each, and a
 * customer with a wallet.
 *
 * It was private to `Tests\Feature\Security\SellerApiPosOwnershipTest` and is here because a SECOND test needs exactly the same world
 * -- the money rule of DR-7 (SEC-E20-04), which is about what the till CHARGES rather than whose goods it may sell. Two copies of a
 * 170-line schema are two answers to "what does this table look like", and this repository has paid for that before: a fixture that
 * declares a column production has not got is invisible on SQLite and red on MySQL.
 *
 * Built on `BuildsSellerApiWorld`, which the using test must also use: the tables below are created through its `createSellerApiTable()`
 * so they are torn down with the rest of its world.
 *
 * It sits in `tests/Feature/Security/` and not in `tests/Support/` ON PURPOSE. The harness-fidelity guards --
 * `HarnessColumnTypesMatchProductionTest`, `HarnessMoneyColumnsMatchProductionTest` and the nullability census -- read
 * `tests/Support/` and hold what they find there to production's own column types and widths. These declarations do not meet that
 * bar: measured on 2026-12-21, moving this file into `tests/Support/` reported **12 money columns narrower than production's**
 * (decimal(16,2) where the 2026_05_07 sweep makes them decimal(40,20)), **two decimals for columns the migrations keep as strings**
 * (`products.discount`, `products.tax`), one `unsignedBigInteger` for a `string(100)` (`storages.data_id`), one declaration the scan
 * cannot read (a looped column name) and **four more nullable disagreements than its census row allows**. Every one of those is a
 * real debt of this fixture and NONE of it is closed here: a refactor that extracts a world must not be the reason a fidelity ceiling
 * is raised, and the file is kept where it was already measured so no census moves and no total is edited. Closing it is work of its
 * own; this trait's only change is that two tests now share the world instead of two copies of it.
 */
trait BuildsSellerApiPosWorld
{
    use BuildsSellerApiWorld;
    use BuildsWhatAHandedOverSaleBooks;

    protected const OWN_PRODUCT = 10;

    protected const OTHER_SELLERS_PRODUCT = 20;

    protected const IN_HOUSE_PRODUCT = 30;

    protected const CUSTOMER = 7;

    protected function createPosTables(): void
    {
        $this->createSellerApiTable('products', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('added_by')->nullable();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->string('code')->nullable();
            $table->boolean('status')->default(true);
            $table->boolean('request_status')->default(true);
            $table->string('product_type')->default('physical');
            $table->string('digital_product_type')->nullable();
            $table->longText('images')->nullable();
            $table->string('thumbnail')->nullable();
            $table->decimal('unit_price', 16, 2)->default(0);
            $table->decimal('purchase_price', 16, 2)->default(0);
            $table->integer('current_stock')->default(0);
            $table->string('category_ids')->nullable();
            $table->text('colors')->nullable();
            $table->text('attributes')->nullable();
            $table->text('choice_options')->nullable();
            $table->text('variation')->nullable();
            $table->string('discount_type')->nullable();
            $table->decimal('discount', 16, 2)->default(0);
            $table->decimal('tax', 16, 2)->default(0);
            $table->string('tax_model')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->integer('minimum_order_qty')->default(1);
            $table->timestamps();
        });
        // A till sale records its stock movement, and InventoryService refuses the WHOLE sale when that record cannot be
        // written, so the till answers 500 without this table. Columns as InventoryService::record() writes them.
        $this->createSellerApiTable('stock_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('type', 24);
            $table->integer('qty_change');
            $table->integer('balance_after')->nullable();
            $table->string('reason', 40)->nullable();
            $table->string('reference_type', 40)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('created_by_type', 24)->nullable();
            $table->timestamps();
        });
        $this->createSellerApiTable('translations', function (Blueprint $table) {
            $table->string('translationable_type');
            $table->unsignedBigInteger('translationable_id');
            $table->string('locale');
            $table->string('key');
            $table->longText('value')->nullable();
        });
        $this->createSellerApiTable('storages', function (Blueprint $table) {
            $table->string('data_type');
            $table->unsignedBigInteger('data_id');
            $table->string('key')->nullable();
            $table->string('value')->nullable();
            $table->timestamps();
        });
        $this->createSellerApiTable('reviews', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->integer('rating')->default(5);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        $this->createSellerApiTable('digital_product_variations', function (Blueprint $table) {
            $table->integer('product_id');
            $table->string('variant_key')->nullable();
            $table->string('file')->nullable();
            $table->timestamps();
        });
        $this->createSellerApiTable('stock_clearance_products', function (Blueprint $table) {
            $table->string('added_by')->nullable();
            $table->integer('user_id')->nullable();
            $table->boolean('is_active')->default(1);
            $table->integer('product_id')->nullable();
            $table->integer('setup_id')->nullable();
            $table->timestamps();
        });
        $this->createSellerApiTable('stock_clearance_setups', function (Blueprint $table) {
            $table->string('setup_by')->nullable();
            $table->boolean('is_active')->default(1);
            $table->dateTime('duration_start_date')->nullable();
            $table->dateTime('duration_end_date')->nullable();
            $table->string('offer_active_time')->nullable();
            $table->string('offer_active_range_start')->nullable();
            $table->string('offer_active_range_end')->nullable();
            $table->timestamps();
        });
        $this->createSellerApiTable('shops', function (Blueprint $table) {
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });
        $this->createSellerApiTable('categories', function (Blueprint $table) {
            $table->string('name')->nullable();
            $table->unsignedBigInteger('parent_id')->default(0);
            $table->integer('position')->default(0);
            $table->timestamps();
        });
        $this->createSellerApiTable('taxes', function (Blueprint $table) {
            $table->string('name')->nullable();
            $table->decimal('tax_rate', 8, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        $this->createSellerApiTable('taxables', function (Blueprint $table) {
            $table->unsignedBigInteger('tax_id')->nullable();
            $table->unsignedBigInteger('taxable_id');
            $table->string('taxable_type');
            $table->string('tax_for')->nullable();
            $table->timestamps();
        });
        $this->createSellerApiTable('colors', function (Blueprint $table) {
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->timestamps();
        });
        $this->createSellerApiTable('users', function (Blueprint $table) {
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->decimal('wallet_balance', 16, 2)->default(0);
            $table->timestamps();
        });
        $this->createSellerApiTable('wallet_transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('transaction_id')->nullable();
            $table->string('reference')->nullable();
            $table->string('transaction_type')->nullable();
            $table->string('payment_method')->nullable();
            $table->decimal('credit', 16, 2)->default(0);
            $table->decimal('debit', 16, 2)->default(0);
            $table->decimal('balance', 16, 2)->default(0);
            $table->decimal('admin_bonus', 16, 2)->default(0);
            $table->timestamps();
        });
        $this->createSellerApiTable('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('shipping_address')->nullable();
            foreach (['customer_type', 'payment_status', 'order_status', 'seller_is', 'payment_method', 'order_type', 'shipping_responsibility', 'verification_code', 'extra_discount_type', 'tax_type', 'coupon_code', 'discount_type', 'coupon_discount_bearer'] as $column) {
                $table->string($column)->nullable();
            }
            $table->text('shipping_address_data')->nullable();
            $table->boolean('checked')->default(false);
            foreach (['extra_discount', 'order_amount', 'init_order_amount', 'total_tax_amount', 'paid_amount', 'discount_amount'] as $column) {
                $table->decimal($column, 16, 2)->default(0);
            }
            $table->timestamps();
        });
        $this->createSellerApiTable('order_details', function (Blueprint $table) {
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->longText('product_details')->nullable();
            $table->integer('qty')->default(1);
            $table->decimal('price', 16, 2)->default(0);
            $table->decimal('tax', 16, 2)->default(0);
            $table->string('tax_model')->nullable();
            $table->decimal('discount', 16, 2)->default(0);
            $table->string('discount_type')->nullable();
            $table->string('delivery_status')->nullable();
            $table->string('payment_status')->nullable();
            $table->string('variant')->nullable();
            $table->text('variation')->nullable();
            $table->timestamps();
        });
        $this->createWhatAHandedOverSaleBooks();
    }

    protected function seedProducts(): void
    {
        $product = fn (int $id, int $userId, string $addedBy, string $name) => DB::table('products')->insert([
            'id' => $id, 'user_id' => $userId, 'added_by' => $addedBy, 'name' => $name, 'slug' => 'product-' . $id, 'code' => 'CODE' . $id,
            'images' => '[]', 'thumbnail' => 'thumb.png', 'unit_price' => 100, 'current_stock' => 50,
            'category_ids' => '[]', 'colors' => '[]', 'attributes' => '[]', 'choice_options' => '[]', 'variation' => '[]',
            'discount_type' => 'flat', 'discount' => 0,
        ]);
        $product(self::OWN_PRODUCT, self::SELLER, 'seller', 'Own product');
        $product(self::OTHER_SELLERS_PRODUCT, self::OTHER_SELLER, 'seller', 'Other sellers product');
        $product(self::IN_HOUSE_PRODUCT, self::IN_HOUSE_ID, 'admin', 'In-house product');
    }

    protected function seedCustomerWithWallet(): void
    {
        DB::table('users')->insert(['id' => self::CUSTOMER, 'f_name' => 'Customer', 'l_name' => 'Wallet', 'wallet_balance' => 1000]);
        DB::table('business_settings')->insert(['type' => 'wallet_status', 'value' => '1']);
    }
}
