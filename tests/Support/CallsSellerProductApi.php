<?php

namespace Tests\Support;

use App\Http\Controllers\RestAPI\v2\seller\ProductController as ProductControllerV2;
use App\Http\Controllers\RestAPI\v3\seller\ProductController as ProductControllerV3;
use App\Models\Seller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The seller apps' add and edit of a product (API v2 and v3), driven so that nothing is ever created: each request is made to fail on a field that has
 * nothing to do with the code (no price), so what is read is only whether the code was one of the refusals. The seller is number 5, approved, with a shop.
 * The test class builds the product table first (BuildsCodeScopeCatalog) and calls createSellerTables() and useTaxIncludedPrices() in its set-up.
 */
trait CallsSellerProductApi
{
    private const SELLER_TOKEN = 'a-seller-token-that-is-longer-than-thirty-characters';

    private function createSellerTables(): void
    {
        // Twice in one day a column this fixture never declared was read in silence here and reported by MySQL a CI round
        // later (`taxables.tax_for`, `sellers.stock_limit`), which is why the verdict was first asked for from this method.
        // `Tests\TestCase::setUp()` now asks for it for every test in the suite, so there is nothing to ask for here.

        // Every column this repository's own migrations add to `sellers`, with the type each declares, because a seller API
        // product save reaches `SellerWebhookEventObserver` -> `InventoryService::stockLimitFor()`, which selects
        // `stock_limit`. A select of a column the table has not got is SILENT on SQLite -- Laravel's SQLite grammar
        // double-quotes identifiers, and a double-quoted identifier that resolves to nothing is read as a string literal, so
        // the read answered the string 'stock_limit', `(int)` made it 0 and the code fell back to the platform default -- and
        // an error on MySQL (run 49053974875 on d18bb3d5: `Unknown column 'stock_limit' in 'field list'`, four Catalog
        // errors). The rest are declared with it so the next read of a seller's own setting does not cost another CI round.
        Schema::dropIfExists('sellers');
        Schema::create('sellers', function ($table) {
            $table->id();
            $table->string('status')->nullable();
            $table->text('auth_token')->nullable();                                 // 2021_05_12_155401
            $table->decimal('sales_commission_percentage', 40, 20)->nullable();     // 2021_07_04_182331, widened 2026_01_22 then 2026_05_07
            $table->string('gst')->nullable();                                      // 2021_09_23_003059
            $table->string('cm_firebase_token')->nullable();                        // 2022_01_11_234310
            $table->string('cm_firebase_token_web')->nullable();                    // 2026_05_10_000001
            $table->boolean('pos_status')->default(0);                              // 2022_02_01_214654
            $table->decimal('minimum_order_amount', 40, 20)->default(0);            // 2023_07_31_111419, widened 2026_01_22 then 2026_05_07
            $table->integer('free_delivery_status')->default(0);                    // 2023_08_24_150009
            $table->decimal('free_delivery_over_amount', 40, 20)->default(0);       // 2023_08_24_150009, widened 2026_01_22 then 2026_05_07
            $table->integer('stock_limit')->default(0);                             // 2025_06_26_233404
            $table->string('app_language')->default('en');                          // 2023_10_21_123433
            $table->softDeletes();
        });
        DB::table('sellers')->insert(['id' => 5, 'status' => 'approved', 'auth_token' => self::SELLER_TOKEN]);

        Schema::dropIfExists('shops');
        Schema::create('shops', function ($table) {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
        });
        DB::table('shops')->insert(['id' => 1, 'seller_id' => 5]);

        // These two were an `id` and a `product_id` and nothing else, which is a shape neither table has. A save that
        // reached either one wrote columns the fixture had not got, so no test could drive one of the four seller API
        // writers all the way to a stored row. Built from their own migrations now, the way `BuildsDigitalFileWorld`
        // and `ProductSharedFileTest` already build the same two.
        foreach (['digital_product_variations', 'product_seos'] as $table) {
            Schema::dropIfExists($table);
        }
        // `storages` as well: every saved ProductSeo asks it whether its image is stored elsewhere. And the two tag
        // tables, which a saved Product's own `tags` relation reads.
        foreach (['storages', 'product_tag', 'tags'] as $table) {
            Schema::dropIfExists($table);
        }
        foreach ([
            '2024_05_26_152030_create_digital_product_variations_table.php',
            '2024_05_26_152339_create_product_seos_table.php',
            '2024_05_30_101603_create_storages_table.php',
        ] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
        // `restock_products`, which a save re-reads per variant to see who is waiting for it, and the two clearance
        // tables, which a saved product asks whether its shop is running a clearance and whether it is in one.
        foreach (['restock_products', 'stock_clearance_setups', 'stock_clearance_products'] as $table) {
            Schema::dropIfExists($table);
        }
        foreach ([
            '2024_10_01_131352_create_restock_products_table.php',
            '2024_11_02_075917_create_stock_clearance_setups_table.php',
            '2024_11_02_075931_create_stock_clearance_products_table.php',
        ] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }

        // These four migrations declare NAMED classes (2023_02_02_114518, 2023_02_02_113330 and the tax module's
        // 2025_05_26_115043 and 2025_05_26_120912), so requiring one a second time is a fatal re-declaration; they are
        // built by hand instead, with every column those files declare.
        Schema::dropIfExists('taxables');
        Schema::create('taxables', function ($definition) {
            $definition->id();
            $definition->string('taxable_type');
            $definition->foreignId('taxable_id');
            $definition->foreignId('tax_id');
            $definition->foreignId('system_tax_setup_id');
            // Modules/TaxModule/database/migrations/2026_05_17_120000_add_tax_for_column_to_tax_tables.php adds this to
            // taxables and order_taxes; both tax writers name it in every insert and in the delete.
            $definition->string('tax_for', 30)->default('tax_for_orders')->nullable()->index();
            $definition->timestamps();
        });
        // This world owns its tables, so it drops first; the columns come from the one owner, which is production's eight.
        Schema::dropIfExists('system_tax_setups');
        SystemTaxSetupsTable::createOnceAndWiden();
        Schema::create('tags', function ($definition) {
            $definition->id();
            $definition->string('tag');
            $definition->timestamps();
        });
        Schema::create('product_tag', function ($definition) {
            $definition->id();
            $definition->foreignId('product_id');
            $definition->foreignId('tag_id');
            $definition->timestamps();
        });
    }

    /** A store whose prices already include tax: the tax set-up the validators ask for is answered from the cache instead of the tax module's tables. */
    private function useTaxIncludedPrices(): void
    {
        Cache::put('tax_system_type_vendor_with_vat', [
            'SystemTaxVat' => ['tax_ids' => [], 'additionalData' => [], 'tax_type' => 'order_wise'],
            'SystemTaxVatType' => 'order_wise', 'is_included' => 1, 'productWiseTax' => false, 'categoryWiseTax' => false, 'taxVats' => collect([]),
        ], 3600);
    }

    /** A store whose setup taxes each product in turn: the block both v3 product forms share then asks every form to name its tax. */
    private function useProductWiseTax(): void
    {
        Cache::put('tax_system_type_vendor_with_vat', [
            'SystemTaxVat' => ['tax_ids' => [], 'additionalData' => [], 'tax_type' => 'product_wise'],
            'SystemTaxVatType' => 'product_wise', 'is_included' => 0, 'productWiseTax' => true, 'categoryWiseTax' => false, 'taxVats' => collect([]),
        ], 3600);
    }

    /** @return array<string, mixed> everything the add and edit validators ask for, except the price */
    private function fields(string $code): array
    {
        return [
            'name' => json_encode(['Serum']), 'lang' => json_encode(['en']), 'description' => json_encode(['A serum']),
            'colors' => '[]', 'images' => '[]', 'color_image' => '[]', 'tags' => '[]', 'choice' => '[]', 'choice_no' => '[]', 'choice_attributes' => '[]',
            'category_id' => 1, 'product_type' => 'physical', 'unit' => 'pc', 'thumbnail' => 'thumbnail.webp', 'discount_type' => 'flat',
            'discount' => 0, 'shipping_cost' => 0, 'minimum_order_qty' => 1, 'code' => $code,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $files what the seller uploaded, if anything: the upload checks of both versions read the files, not only the input
     */
    private function sellerRequest(string $uri, array $input, array $files = []): Request
    {
        $request = Request::create($uri, 'POST', $input, [], $files, ['HTTP_AUTHORIZATION' => 'Bearer ' . self::SELLER_TOKEN]);
        $request['seller'] = (new Seller())->forceFill(['id' => 5]);
        $this->app->instance('request', $request);

        return $request;
    }

    /** @return list<string> the fields the answer refuses */
    private function refusals(JsonResponse $response): array
    {
        return array_map(static fn (array $error): string => $error['code'], $response->getData(true)['errors'] ?? []);
    }

    private function v3Add(string $code): array
    {
        return $this->refusals($this->v3AddAnswer($code));
    }

    private function v3Update(int $productId, string $code): array
    {
        return $this->refusals($this->v3UpdateAnswer($productId, $code));
    }

    /**
     * @param array<string, mixed> $files
     * @param array<string, mixed> $extra fields of this request that differ from the ordinary physical product (the digital ones, for instance)
     */
    private function v3AddAnswer(string $code, array $files = [], array $extra = []): JsonResponse
    {
        $input = array_merge($this->fields($code), $extra);

        return app(ProductControllerV3::class)->add_new($this->sellerRequest('/api/v3/seller/products/add', $input, $files));
    }

    /**
     * @param array<string, mixed> $files
     * @param array<string, mixed> $extra
     */
    private function v3UpdateAnswer(int $productId, string $code, array $files = [], array $extra = []): JsonResponse
    {
        $input = array_merge($this->fields($code), $extra);

        return app(ProductControllerV3::class)->updateProduct($this->sellerRequest("/api/v3/seller/products/update/{$productId}", $input, $files), $productId);
    }

    /**
     * What the answer says about one field, rather than only which fields it refuses.
     *
     * @return list<string>
     */
    private function refusalsAboutTheField(JsonResponse $response, string $field): array
    {
        $said = [];
        foreach ($response->getData(true)['errors'] ?? [] as $error) {
            if ($error['code'] === $field) {
                $said[] = $error['message'];
            }
        }

        return $said;
    }

    /** @return array<string, mixed> what the v2 add and edit validators ask for, except the price */
    private function v2Fields(string $code): array
    {
        return [
            'name' => ['Serum'], 'lang' => ['en'], 'description' => ['A serum'], 'category_id' => 1, 'product_type' => 'physical', 'unit' => 'pc',
            'images' => ['image.webp'], 'thumbnail' => 'thumbnail.webp', 'discount_type' => 'flat', 'tax' => 0, 'purchase_price' => 5, 'discount' => 0,
            'shipping_cost' => 0, 'minimum_order_qty' => 1, 'code' => $code,
        ];
    }

    private function v2Add(string $code): array
    {
        return $this->refusals($this->v2AddAnswer($code));
    }

    private function v2Update(int $productId, string $code): array
    {
        return $this->refusals($this->v2UpdateAnswer($productId, $code));
    }

    /**
     * @param array<string, mixed> $extra fields of this request that differ from the ordinary physical product -- a price, for instance,
     *                                    which `v2Fields()` leaves out so that a request about the code creates nothing
     */
    private function v2AddAnswer(string $code, array $extra = []): JsonResponse
    {
        $input = array_merge($this->v2Fields($code), $extra);

        return app(ProductControllerV2::class)->add_new($this->sellerRequest('/api/v2/seller/products/add', $input));
    }

    /** @param array<string, mixed> $extra */
    private function v2UpdateAnswer(int $productId, string $code, array $extra = []): JsonResponse
    {
        $input = array_merge($this->v2Fields($code), $extra);

        return app(ProductControllerV2::class)->update($this->sellerRequest("/api/v2/seller/products/update/{$productId}", $input), $productId);
    }
}
