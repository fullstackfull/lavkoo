<?php

namespace Tests\Support;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\SellerMiddleware;
use App\Http\Middleware\SellerStaffAccessMiddleware;
use App\Models\Admin;
use App\Models\Seller;
use App\Services\Catalogue\ProductMoneyUnit;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Storefront\StorefrontCatalog;
use CreateCartsTable;
use CreateShippingTypesTable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Rap2hpoutre\FastExcel\FastExcel;

/**
 * One shop that sells one product in Saudi Arabia and in Kuwait, on a platform that keeps its own prices at a rate: the riyal is 3.75 to the
 * base and the dinar is Kuwait's own. An amount that is converted where it should have been stored as typed, or stored as typed where it should
 * have been converted, is therefore always another number.
 *
 * Both copies are rows of the shop's own, with the same variants, so whichever door writes one of them the other can be compared column by column.
 * Every door here is a real route with its real middleware: what is left out is who may enter it (the sign-in and the module switches), which
 * other tests hold, and never the market or the money.
 */
trait SellsOneProductInTwoMarkets
{
    use BuildsSellerMarketWorld;
    use BuildsStorefrontMoneyWorld;
    use GrantsSellerMarkets;
    use WritesTemporaryFiles;

    protected const IN_SAUDI_ARABIA = 9101;

    protected const IN_KUWAIT = 9102;

    protected const RIYALS_TO_THE_BASE = 3.75;

    protected function sellOneProductInTwoMarkets(): void
    {
        $this->buildSellerMarketWorld();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->createTheDigitalCatalogueTables();
        $this->createTheClearanceTables();
        $this->createTheSellerCentreTables();
        Schema::dropIfExists('system_tax_setups');
        SystemTaxSetupsTable::createOnceAndWiden();
        $this->createTheBasketsAProductUpdateReads();
        $this->switchStorefrontsOn();
        config(['gcc.storefronts.currency.enabled' => true]);
        StorefrontCatalog::flush();
        $this->useThePlatformsOwnMoney();

        $this->insertSellerProduct(id: self::IN_SAUDI_ARABIA, sellerId: self::SELLER, market: 'SA', stock: 5, unitPrice: 20);
        $this->insertSellerProduct(id: self::IN_KUWAIT, sellerId: self::SELLER, market: 'KW', stock: 5, unitPrice: 7.5);
        DB::table('shops')->insert(['author_type' => 'admin', 'name' => 'The house itself', 'slug' => 'the-house']);
        // The forms refuse a product that has no picture, and the browser posts none again for one that has.
        $picture = json_encode([['image_name' => 'product.webp', 'storage' => 'public']]);
        DB::table('products')->update(['images' => $picture, 'thumbnail' => 'product.webp']);
    }

    private function useThePlatformsOwnMoney(): void
    {
        foreach (['decimal_point_settings' => '2', 'currency_symbol_position' => 'left', 'stock_limit' => '10'] as $setting => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $setting], ['value' => $value]);
        }

        $this->runThePlatformAs('multi_currency');
    }

    /** Saving a product prices the shipping of the baskets that hold it, so both panels ask these two tables. */
    private function createTheBasketsAProductUpdateReads(): void
    {
        $this->dropTheBaskets();
        require_once database_path('migrations/2021_10_02_185124_create_carts_table.php');
        require_once database_path('migrations/2022_03_13_111914_create_shipping_types_table.php');
        (new CreateCartsTable())->up();
        (new CreateShippingTypesTable())->up();
    }

    private function dropTheBaskets(): void
    {
        Schema::dropIfExists('carts');
        Schema::dropIfExists('shipping_types');
    }

    protected function dropTheTwoMarkets(): void
    {
        $this->dropTheBaskets();
        $this->dropTheSellerCentreTables();
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();
        StorefrontCatalog::flush();
    }

    /** The shop is granted these markets and the grant is read, on the panel and by the app alike. */
    protected function theShopWorksIn(string ...$markets): void
    {
        config([SellerMarketScope::SWITCH => true]);

        foreach ($markets as $market) {
            $this->grantMarket(sellerId: self::SELLER, market: $market);
        }
    }

    // ---- the doors --------------------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $fields
     * @param array<string, UploadedFile> $files
     */
    protected function vendorPanel(string $method, string $uri, array $fields = [], array $files = []): TestResponse
    {
        $this->withoutMiddleware([
            MaintenanceModeMiddleware::class, ActivationCheckMiddleware::class, SellerMiddleware::class, SellerStaffAccessMiddleware::class,
        ]);
        $this->actingAs(Seller::query()->findOrFail(self::SELLER), 'seller');

        return $this->call(method: strtoupper($method), uri: '/vendor/' . $uri, parameters: $fields, files: $files);
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, UploadedFile> $files
     */
    protected function adminPanel(string $method, string $uri, array $fields = [], array $files = []): TestResponse
    {
        $this->withoutMiddleware([
            MaintenanceModeMiddleware::class, ActivationCheckMiddleware::class, AdminMiddleware::class, ModulePermissionMiddleware::class,
        ]);
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'name' => 'Master admin', 'admin_role_id' => 1, 'status' => 1]), 'admin');

        return $this->call(method: strtoupper($method), uri: '/admin/' . $uri, parameters: $fields, files: $files);
    }

    /**
     * The product form of either panel, as the browser posts it.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected function panelForm(array $overrides = []): array
    {
        return $overrides + [
            'name' => ['Serum'], 'lang' => ['en'], 'description' => ['A serum'], 'code' => 'SERUM100', 'category_id' => 4, 'sub_category_id' => 5,
            'sub_sub_category_id' => 6, 'product_type' => 'physical', 'unit' => 'pc', 'unit_price' => 10, 'tax' => 0, 'tax_type' => 'percent',
            'tax_model' => 'exclude', 'discount' => 0, 'discount_type' => 'flat', 'current_stock' => 5, 'minimum_order_qty' => 1,
            'shipping_cost' => 0, 'existing_thumbnail' => 'existing.webp',
        ];
    }

    /**
     * The seller app's form. The older API posts its lists as lists where the current one posts them as JSON text.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected function legacyAppForm(array $overrides = []): array
    {
        return $overrides + [
            'name' => ['Serum'], 'lang' => ['en'], 'description' => ['A serum'], 'images' => ['image.webp'], 'code' => 'SERUM100',
            'tax' => 0, 'tax_type' => 'percent', 'purchase_price' => 5, 'colors' => [], 'tags' => [], 'choice' => [], 'choice_no' => [],
            'choice_attributes' => [],
        ] + $this->addProductBody();
    }

    /**
     * The two boxes a variant posts under a name of its own, with the option that names it.
     *
     * @return array<string, mixed>
     */
    protected function oneSize(string $price): array
    {
        return [
            'choice_no' => [1], 'choice' => ['Size'], 'choice_attributes' => ['1'], 'choice_options_1' => ['S'],
            'price_S' => $price, 'qty_S' => 5, 'sku_S' => 'SKU-S',
        ];
    }

    /**
     * One extension of a digital product with one option in it, under the names the product form posts for its price.
     *
     * @return array<string, mixed>
     */
    protected function oneDigitalFile(string $price): array
    {
        return [
            'product_type' => 'digital', 'digital_product_type' => 'ready_after_sell', 'extensions_type' => ['pdf'],
            'extensions_options_pdf' => ['Large'], 'digital_product_variant_key' => ['pdf_large' => 'pdf-Large'],
            'digital_product_sku' => ['pdf_large' => 'SKU-PDF'], 'digital_product_price' => ['pdf_large' => $price],
        ];
    }

    /** The same fields as the seller app sends them: a list is JSON text, except the options of an attribute. */
    protected function asTheAppPosts(array $fields): array
    {
        return collect($fields)->map(static fn (mixed $value, string $field): mixed => is_array($value) && !str_starts_with($field, 'choice_options_')
            ? json_encode($value)
            : $value)->all();
    }

    /**
     * Saves a product through one of the forms that edit one, each at its own route.
     *
     * @param array<string, mixed> $fields as the panels post them
     */
    protected function editThrough(string $form, int $productId, array $fields): TestResponse
    {
        $answer = $this->postEditThrough($form, $productId, $fields);
        $this->assertSaved(answer: $answer, by: $form);

        return $answer;
    }

    /** @param array<string, mixed> $fields as the panels post them */
    protected function postEditThrough(string $form, int $productId, array $fields): TestResponse
    {
        $fields += ['code' => $this->stored($productId)->code];

        return match ($form) {
            'admin' => $this->adminPanel(method: 'post', uri: 'products/update/' . $productId, fields: $this->panelForm($fields)),
            'vendor' => $this->vendorPanel(method: 'post', uri: 'products/update/' . $productId, fields: $this->panelForm($fields)),
            'v3' => $this->sellerApi('put', 'products/update/' . $productId, $this->addProductBody($this->asTheAppPosts($fields) + [
                'images' => json_encode([['image_name' => 'product.webp', 'storage' => 'public']]),
            ] + $this->theCurrencyAnAppNames($productId))),
            'v2' => $this->legacySellerApi('put', 'products/update/' . $productId, $this->legacyAppForm($fields + $this->theCurrencyAnAppNames($productId))),
        };
    }

    /**
     * An app posts back the currency it was told a product's amounts are in, and none where it was told none.
     *
     * @return array{currency?: string}
     */
    protected function theCurrencyAnAppNames(int $productId): array
    {
        $currency = app(ProductMoneyUnit::class)->forTheApp(product: $this->stored($productId))['currency'];

        return $currency === null ? [] : ['currency' => $currency];
    }

    /**
     * Imports a sheet of one product at a panel's own route and answers the row it became.
     *
     * @param array<string, mixed> $cells
     * @param array<string, mixed> $fields what the import screen posts beside the sheet
     */
    protected function importThrough(string $panel, array $cells, array $fields = []): object
    {
        $path = $this->temporaryFile(extension: 'xlsx', contents: '');
        (new FastExcel(collect([$cells + [
            'name' => 'Imported serum', 'category_id' => 4, 'sub_category_id' => '', 'sub_sub_category_id' => '', 'brand_id' => '', 'unit' => 'pc',
            'minimum_order_qty' => 1, 'status' => 1, 'refundable' => 0, 'youtube_video_url' => '', 'unit_price' => 10, 'tax_ids' => '999',
            'discount' => 0, 'discount_type' => 'flat', 'current_stock' => 5, 'details' => '', 'thumbnail' => '',
        ]])))->export($path);
        $sheet = new UploadedFile(path: $path, originalName: 'products.xlsx', test: true);

        return $this->productAddedBy(write: fn () => $this->assertSaved(
            answer: $this->{$panel}(method: 'post', uri: 'products/bulk-import', fields: $fields, files: ['products_file' => $sheet]),
            by: 'the import of ' . $panel,
        ));
    }

    /** The one product a write added: a write that adds none says nothing about the one it should have added. */
    protected function productAddedBy(callable $write): object
    {
        $last = (int) DB::table('products')->max('id');
        $write();
        $added = DB::table('products')->where('id', '>', $last)->get();
        $this->assertCount(1, $added);

        return $added->first();
    }

    /** A form that was refused writes nothing, so nothing may be read from the rows until this has been asked. */
    protected function assertSaved(TestResponse $answer, string $by): void
    {
        $this->assertContains($answer->status(), [200, 302], $by . ' answered ' . $answer->status() . ': ' . substr((string) $answer->getContent(), 0, 600));
        $answer->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('"errors"', (string) $answer->getContent(), $by . ' refused the form');
    }

    // ---- what was stored --------------------------------------------------------------------------------------------------------

    protected function stored(int $productId): object
    {
        return DB::table('products')->where('id', $productId)->first();
    }

    protected function storedVariantPrice(int $productId): float
    {
        return (float) json_decode((string) $this->stored($productId)->variation, true)[0]['price'];
    }

    protected function assertStoredAmount(float $expected, mixed $stored, string $message): void
    {
        $this->assertEqualsWithDelta($expected, (float) $stored, 0.0000001, $message . ', where ' . $stored . ' was stored');
    }
}
