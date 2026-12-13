<?php

namespace Tests\Support;

use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * The product table the SKU and barcode tests need: only the columns a code lookup, a seller scan and a bulk import touch. Like the other
 * schema builders it is INFERRED from the models and the code that reads it (the installation dump is not in the repository), so it proves
 * the logic and not the live schema. Tables are dropped before they are built: on a real engine the database must be a throwaway one.
 */
trait BuildsCodeScopeCatalog
{
    protected function buildCodeScopeProducts(bool $withCountryColumn = true): void
    {
        $this->refuseToDropTablesOutsideATestDatabase();
        Schema::dropIfExists('products');
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->string('code')->nullable();
            $table->string('barcode')->nullable();
            $table->string('added_by')->default('admin');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('product_type')->default('physical');
            $table->boolean('status')->default(true);
            $table->boolean('request_status')->default(true);
            $table->decimal('unit_price', 40, 20)->default(10);
            $table->text('variation')->nullable();
            $table->string('fulfillment_provider')->nullable();
            $table->text('bought_together_ids')->nullable();
            $table->unsignedBigInteger('shop_id')->nullable();
            $table->string('category_ids')->nullable();
            $table->string('category_id')->nullable();
            $table->string('sub_category_id')->nullable();
            $table->string('sub_sub_category_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->string('unit')->nullable();
            $table->integer('minimum_order_qty')->default(1);
            $table->boolean('refundable')->default(false);
            $table->decimal('purchase_price', 40, 20)->default(0);
            $table->string('discount')->default(0);
            $table->string('discount_type')->nullable();
            $table->decimal('shipping_cost', 40, 20)->default(0);
            $table->integer('current_stock')->default(0);
            $table->longText('details')->nullable();
            $table->string('video_provider')->nullable();
            $table->string('video_url')->nullable();
            $table->longText('images')->nullable();
            $table->string('thumbnail')->nullable();
            $table->string('thumbnail_storage_type')->nullable();
            $table->text('colors')->nullable();
            $table->text('attributes')->nullable();
            $table->text('choice_options')->nullable();
            $table->boolean('featured_status')->default(false);
            // The columns the four seller API product writers insert and this table did not declare, each as its own
            // migration declares it. Without them a save that reaches the INSERT is a QueryException on SQLite and a
            // 1054 on MySQL, so no test could drive one of the four writers all the way to a stored row.
            $table->string('digital_product_type', 30)->nullable();                  // 2022_08_11_172839
            $table->string('digital_file_ready')->nullable();                        // 2022_08_11_172839
            $table->string('digital_file_ready_storage_type', 10)->default('public')->nullable();  // 2024_07_03_130217
            // 2023_02_06_124447 declares `color_image` NOT NULL with no default. It is nullable here on purpose: the
            // connection's `strict` is false (config/database.php), so MySQL accepts an insert that omits the column and
            // substitutes '', and seller API v2's `add_new` DOES omit it. SQLite enforces NOT NULL whatever the mode, so
            // declaring it as production declares it would make that path untestable here while it works in production.
            $table->text('color_image')->nullable();
            $table->boolean('multiply_qty')->nullable();                             // 2022_03_14_074413
            $table->longText('digital_product_file_types')->nullable();              // 2024_05_27_184401
            $table->longText('digital_product_extensions')->nullable();              // 2024_05_27_184401
            $table->string('preview_file')->nullable();                              // 2024_08_04_123750
            $table->string('preview_file_storage_type')->default('public')->nullable();  // 2024_08_04_123750
            $table->string('tax')->nullable();                                        // 2025_08_23_235027 (its final shape)
            $table->string('tax_type')->nullable();                                   // 2025_08_23_235027
            $table->string('tax_model')->nullable();                                  // 2025_08_23_235027
            $table->string('meta_title')->nullable();                                // 2021_08_07_190655
            $table->string('meta_description')->nullable();                           // 2021_08_07_190655
            $table->string('meta_image')->nullable();                                 // 2021_08_07_190655
            $table->timestamps();
        });

        if ($withCountryColumn) {
            $this->addStorefrontCountryColumn();
        }
        StorefrontCatalog::flush();
    }

    /**
     * The two relations every loaded Product brings along, the settings table the model reads while it loads, and the two
     * join tables a product SAVE rewrites for a digital product's authors and publishing houses -- which every seller API
     * save touches whatever the product type, through `updateProductAuthorAndPublishingHouse()`.
     */
    protected function buildCodeScopeRelationTables(): void
    {
        $this->refuseToDropTablesOutsideATestDatabase();
        foreach (['translations', 'reviews', 'business_settings', 'digital_product_authors', 'digital_product_publishing_houses'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
        });
        foreach (['product_brand' => '1', 'digital_product' => '0', 'business_mode' => 'multi'] as $type => $value) {
            DB::table('business_settings')->insert(['type' => $type, 'value' => $value]);
        }

        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->string('translationable_type');
            $table->unsignedBigInteger('translationable_id');
            $table->string('locale');
            $table->string('key');
            $table->longText('value')->nullable();
        });
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->boolean('status')->default(true);
        });

        // 2024_08_04_124023 and 2024_08_04_124046, each as its own migration declares it.
        Schema::create('digital_product_authors', function (Blueprint $table) {
            $table->id();
            $table->integer('author_id');
            $table->integer('product_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
        });
        Schema::create('digital_product_publishing_houses', function (Blueprint $table) {
            $table->id();
            $table->integer('publishing_house_id');
            $table->integer('product_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
        });
    }

    /** A real engine keeps its tables between tests, so a database whose name does not say "test", or an environment that is not "testing", is refused before anything is dropped. */
    protected function refuseToDropTablesOutsideATestDatabase(): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() === 'sqlite') {
            return;
        }

        $database = (string) $connection->getDatabaseName();
        if (!app()->environment('testing') || !preg_match('/(^|_)test(s|ing)?($|_)/i', $database)) {
            throw new RuntimeException("Refusing to drop tables of '{$database}': the test database name must contain 'test' and APP_ENV must be 'testing'.");
        }
    }

    /** Adds the column the way the migration adds it. */
    protected function addStorefrontCountryColumn(): void
    {
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        StorefrontCatalog::flush();
    }

    protected function dropStorefrontCountryColumn(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('storefront_country'));
        StorefrontCatalog::flush();
    }

    protected function scopeCodesByCountry(bool $on = true): void
    {
        config(['gcc.catalog.country_scoped_codes' => $on]);
    }

    /** @param array<string, mixed> $extra */
    protected function insertCodedProduct(string $code, string $country = 'SA', ?string $barcode = null, array $extra = []): int
    {
        // `color_image` is NOT NULL in production and carries no default, so every insert there names it; this one does too.
        $row = array_merge(['name' => 'Product ' . $code, 'code' => $code, 'barcode' => $barcode, 'color_image' => '[]'], $extra);
        if (Schema::hasColumn('products', 'storefront_country')) {
            $row['storefront_country'] = $country;
        }

        return (int) DB::table('products')->insertGetId($row);
    }
}
