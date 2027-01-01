<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Structure\RealStructure;

/**
 * An INFERRED minimal schema for the core store tables this feature reads.
 *
 * The real `products`, `orders` and `order_details` tables come from the proprietary installation dump,
 * which is not in the repository (see app/Console/Commands/BootstrapTestSchema.php). These definitions are
 * reconstructed from the models and from the code that writes them; they hold only the columns the
 * fulfillment feature touches. They prove the feature's own logic. They do NOT prove behaviour against the
 * live schema — that needs a staging database restored from the real dump.
 *
 * The feature's own tables are created by the REAL migrations, not redefined here.
 */
trait BuildsFulfillmentSchema
{
    use RefusesToTouchALiveDatabase;

    protected function buildCoreSchema(): void
    {
        $this->startFromAnEmptyTestDatabase();

        Schema::create('business_settings', function (Blueprint $t) {
            $t->id();
            $t->string('type')->nullable();
            $t->longText('value')->nullable();
            $t->timestamps();
        });

        Schema::create('currencies', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('symbol', 20)->nullable();
            $t->string('code', 20)->nullable();
            $t->string('exchange_rate')->default(1);
            $t->boolean('status')->default(1);
            $t->timestamps();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_id')->nullable();
            $t->string('name')->nullable();
            $t->string('slug')->nullable();
            $t->string('code')->nullable();
            $t->string('barcode')->nullable();
            $t->string('added_by')->default('admin');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('product_type')->default('physical');
            $t->string('digital_product_type')->nullable();
            $t->string('digital_file_ready')->nullable();
            $t->longText('digital_product_file_types')->nullable();
            $t->longText('digital_product_extensions')->nullable();
            $t->string('category_ids')->nullable();
            $t->string('category_id')->nullable();
            $t->string('sub_category_id')->nullable();
            $t->string('sub_sub_category_id')->nullable();
            $t->unsignedBigInteger('brand_id')->nullable();
            $t->string('unit')->nullable();
            $t->longText('details')->nullable();
            $t->text('colors')->nullable();
            $t->text('choice_options')->nullable();
            $t->text('attributes')->nullable();
            $t->decimal('unit_price', 40, 20)->default(0);
            $t->decimal('purchase_price', 40, 20)->default(0);
            $t->string('tax')->default(0);
            $t->string('tax_type')->nullable();
            $t->string('tax_model')->nullable();
            $t->string('discount')->default(0);
            $t->string('discount_type')->nullable();
            $t->integer('current_stock')->default(0);
            $t->integer('minimum_order_qty')->default(1);
            $t->string('video_provider')->nullable();
            $t->string('video_url')->nullable();
            $t->longText('variation')->nullable();
            $t->integer('status')->default(1);
            $t->boolean('request_status')->default(1);
            $t->decimal('shipping_cost', 40, 20)->default(0);
            $t->boolean('multiply_qty')->default(0);
            $t->text('color_image')->nullable();
            $t->longText('images')->nullable();
            $t->string('thumbnail')->nullable();
            $t->string('thumbnail_storage_type')->nullable();
            $t->string('meta_title')->nullable();
            // The stock reconciler's own list reads both -- `select "id", "name", "current_stock", "product_type",
            // "variant_product", "status", "published", "request_status", "updated_at" from "products" where
            // "current_stock" <= ?`. No migration declares either column, so the only type evidence is the schema dump
            // and the model, and GrantsSellerMarkets records both: `integer` nullable for each. `published` is NOT the
            // `boolean` BuildsProductCatalog declares -- that one is `banners.published`, a different table.
            $t->integer('variant_product')->nullable();
            $t->integer('published')->nullable();
            $t->timestamps();
        });

        Schema::create('shops', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('seller_id')->nullable();
            $t->string('author_type')->default('admin');
            $t->string('name')->nullable();
            $t->timestamps();
        });
        \Illuminate\Support\Facades\DB::table('shops')->insert(['id' => 1, 'author_type' => 'admin', 'name' => 'In-house shop']);

        Schema::create('admin_roles', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->text('module_access')->nullable();
            $t->boolean('status')->default(1);
            $t->timestamps();
        });
        \Illuminate\Support\Facades\DB::table('admin_roles')->insert([
            ['id' => 1, 'name' => 'Master Admin', 'module_access' => null, 'status' => 1],
            ['id' => 2, 'name' => 'Catalog only', 'module_access' => json_encode(['catalog']), 'status' => 1],
            ['id' => 3, 'name' => 'Third-party setup', 'module_access' => json_encode(['3rd_party_setup']), 'status' => 1],
        ]);

        Schema::create('admins', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('email')->nullable();
            $t->unsignedBigInteger('admin_role_id')->default(1);
            $t->boolean('status')->default(1);
            $t->timestamps();
        });
        \Illuminate\Support\Facades\DB::table('admins')->insert([
            ['id' => 1, 'name' => 'Admin', 'email' => 'master@example.test', 'admin_role_id' => 1],
            ['id' => 2, 'name' => 'Catalog admin', 'email' => 'catalog@example.test', 'admin_role_id' => 2],
            ['id' => 3, 'name' => 'Integrations admin', 'email' => 'integrations@example.test', 'admin_role_id' => 3],
        ]);

        Schema::create('storages', function (Blueprint $t) {
            $t->id();
            $t->string('data_type');
            $t->string('data_id', 100)->index();
            $t->string('key')->nullable();
            $t->string('value')->nullable();
            $t->timestamps();
        });

        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('slug')->nullable();
            $t->unsignedBigInteger('parent_id')->default(0);
            $t->integer('position')->default(0);
            $t->timestamps();
        });

        Schema::create('translations', function (Blueprint $t) {
            $t->id();
            $t->string('translationable_type');
            $t->unsignedBigInteger('translationable_id');
            $t->string('locale');
            $t->string('key');
            $t->longText('value')->nullable();
            $t->timestamps();
        });

        Schema::create('attributes', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('orders', function (Blueprint $t) {
            $t->unsignedBigInteger('id')->primary();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->boolean('is_guest')->default(false);
            // Written as 'customer' for a GUEST order too, by every writer of it, which is why a filter on it tells a guest order from
            // nobody's; `is_guest` above is the column that does. Declared so a query that reads it is answered rather than refused.
            $t->string('customer_type')->nullable();
            $t->string('order_status')->default('pending');
            $t->string('payment_status')->default('unpaid');
            $t->string('payment_method')->nullable();
            $t->decimal('order_amount', 40, 20)->default(0);
            $t->decimal('paid_amount', 40, 20)->default(0);
            $t->decimal('shipping_cost', 40, 20)->default(0);
            $t->string('order_type')->default('default_type');
            $t->string('is_pause', 20)->default(0);   // 2022_10_29_182930: a string(20), cast to boolean by App\Models\Order
            $t->text('order_note')->nullable();
            $t->text('shipping_address_data')->nullable();
            $t->string('seller_is')->default('admin');
            $t->unsignedBigInteger('seller_id')->nullable();
            // The coupon quick view of the vendor panel counts the orders a coupon was used on, by `orders.coupon_code` against `coupons.code`
            // (2021_09_20_020716_add_coupon_code_to_orders_table). Without the column that read is a 500 instead of the answer under test.
            $t->string('coupon_code')->nullable();
            // The checkout a coupon use is counted by: the orders of one checkout share a group, so a count of uses groups on this column
            // (2021_10_04_153201_add_col_to_order_table, string with that default). Without it the count is a SQL error, not an answer.
            $t->string('order_group_id')->default('def-order-group');
            $t->timestamps();
        });

        Schema::create('order_details', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('order_id');
            $t->unsignedBigInteger('product_id')->nullable();
            $t->unsignedBigInteger('seller_id')->nullable();
            $t->longText('product_details')->nullable();
            $t->integer('qty')->default(1);
            $t->decimal('price', 40, 20)->default(0);
            $t->decimal('discount', 40, 20)->default(0);
            $t->decimal('tax', 40, 20)->default(0);
            $t->string('tax_model')->nullable();
            $t->string('variant')->nullable();
            $t->longText('variation')->nullable();
            $t->string('delivery_status')->default('pending');
            $t->string('payment_status')->default('unpaid');
            $t->timestamps();
        });

        // The Product model loads its reviews with every query (a global scope), so any code that reads a product through the model needs the table.
        Schema::create('reviews', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('product_id')->nullable();
            $t->unsignedBigInteger('delivery_man_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->boolean('status')->default(true);
            $t->timestamps();
        });

        Schema::create('carts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->boolean('is_guest')->default(false);
            $t->string('cart_group_id')->nullable();
            $t->unsignedBigInteger('product_id')->nullable();
            $t->string('product_type', 20)->default('physical');
            $t->boolean('is_checked')->default(true);
            // A guest cart read asks for it -- `select "product_id", "quantity", "price" from "carts" where ...`.
            // `integer` defaulting 1, as BuildsProductCatalog declares it.
            $t->integer('quantity')->default(1);
            $t->decimal('price', 40, 20)->default(0);
            $t->timestamps();
        });
    }

    /**
     * The default test database is an in-memory SQLite connection that starts empty. CI also runs these
     * tests on a real MySQL service, whose tables survive between tests, so it is emptied first - but only
     * if it is unmistakably a throwaway database. Never drops anything on a database that is not.
     */
    private function startFromAnEmptyTestDatabase(): void
    {
        $this->refuseUnlessTheDatabaseIsThrowaway();

        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::dropAllTables();
        RealStructure::lay();
    }

    /** Run the feature's REAL migrations against the in-memory database. */
    protected function runFulfillmentMigrations(): void
    {
        foreach ([
            '2026_11_05_100000_create_provider_fulfillment_tables.php',
            '2026_11_05_100100_add_fulfillment_provider_to_products_table.php',
        ] as $file) {
            (require database_path('migrations/' . $file))->up();
        }
    }
}
