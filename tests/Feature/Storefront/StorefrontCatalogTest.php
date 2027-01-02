<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use App\Models\Seller;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\TestCase;

/**
 * Every product belongs to one country. A request bound to a storefront sees that country's products only, so a price or a stock level
 * is never shared with another country. While storefronts are off, and for anything that was not bound to a storefront, the catalog is
 * exactly what it was.
 */
class StorefrontCatalogTest extends TestCase
{
    use BuildsStorefrontCatalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCatalogTables();
        $this->runStorefrontCountryMigration();

        $this->insertCatalogProduct(id: 1, name: 'Saudi serum', price: 40, stock: 12);
        $this->insertCatalogProduct(id: 2, name: 'Emirati serum', price: 55, stock: 3, country: 'AE');
        $this->insertCatalogProduct(id: 3, name: 'Kuwaiti serum', price: 9, stock: 7, country: 'KW');
    }

    private function switchStorefrontsOn(): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.countries.AE.active' => true,
            'gcc.storefronts.countries.KW.active' => true,
        ]);
    }

    private function serveRequestFrom(string $country): void
    {
        app()->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->context(explicitChoice: $country));
    }

    private function visibleProductIds(): array
    {
        return Product::query()->active()->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_a_product_added_without_a_country_is_a_saudi_product(): void
    {
        $this->assertSame('SA', DB::table('products')->where('id', 1)->value('storefront_country'));
    }

    public function test_the_migration_can_run_twice_and_be_rolled_back(): void
    {
        DB::table('products')->where('storefront_country', '<>', 'SA')->delete();
        $migration = require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php');

        $migration->up();
        $this->assertTrue(Schema::hasColumn('products', 'storefront_country'));

        $migration->down();
        $this->assertFalse(Schema::hasColumn('products', 'storefront_country'));

        $migration->down();
        $this->assertFalse(Schema::hasColumn('products', 'storefront_country'));
    }

    public function test_the_rollback_is_refused_while_a_product_of_another_country_exists(): void
    {
        $migration = require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php');

        try {
            $migration->down();
            $this->fail('the rollback would have merged the catalogues');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('another country', $refusal->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('products', 'storefront_country'));
        $this->assertSame('AE', DB::table('products')->where('id', 2)->value('storefront_country'));
    }

    public function test_the_column_carries_no_index_because_the_optimizer_merges_it_with_the_selective_ones(): void
    {
        $indexesOfTheColumn = collect(Schema::getIndexes('products'))->filter(fn (array $index) => in_array('storefront_country', $index['columns'], true));

        $this->assertCount(0, $indexesOfTheColumn);
    }

    public function test_a_rollback_also_removes_the_index_an_operator_added_by_the_runbook(): void
    {
        DB::table('products')->where('storefront_country', '<>', 'SA')->delete();
        Schema::table('products', fn ($table) => $table->index(['storefront_country', 'id'], 'products_storefront_id_idx'));
        $migration = require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php');

        $migration->down();

        $this->assertFalse(Schema::hasColumn('products', 'storefront_country'));
        $this->assertFalse(Schema::hasIndex('products', 'products_storefront_id_idx'));
    }

    public function test_a_country_code_is_compared_byte_for_byte_in_sql(): void
    {
        $this->switchStorefrontsOn();
        DB::table('products')->insert(['id' => 4, 'name' => 'Lower case serum', 'added_by' => 'admin', 'status' => 1, 'request_status' => 1, 'storefront_country' => 'sa']);
        $this->serveRequestFrom('SA');

        $this->assertSame([1], $this->visibleProductIds());
    }

    public function test_while_storefronts_are_off_every_product_is_visible_whatever_its_country(): void
    {
        $this->serveRequestFrom('AE');

        $this->assertSame([1, 2, 3], $this->visibleProductIds());
    }

    public function test_a_request_that_was_not_bound_to_a_storefront_is_not_narrowed(): void
    {
        $this->switchStorefrontsOn();

        $this->assertSame([1, 2, 3], $this->visibleProductIds());
    }

    public function test_a_storefront_request_the_middleware_has_not_reached_yet_is_narrowed_to_the_storefront_it_asks_for(): void
    {
        $this->switchStorefrontsOn();

        $this->serveAsHttpRequest('/products?storefront=AE');
        $this->assertSame([2], $this->visibleProductIds());

        $this->serveAsHttpRequest('/products', ['X-Storefront' => 'KW']);
        $this->assertSame([3], $this->visibleProductIds());

        $this->serveAsHttpRequest('/products');
        $this->assertSame([1], $this->visibleProductIds());
    }

    /** The list of the shops named, in every market, the sellers of all the others: each led to a page with no product on it. */
    public function test_a_seller_who_sells_nothing_here_is_not_among_the_shops_of_this_storefront(): void
    {
        DB::table('sellers')->insert(array_map(static fn (int $id): array => ['id' => $id, 'status' => 'approved'], [11, 12, 13, 14]));
        foreach ([[11, 'SA'], [12, 'AE'], [12, 'SA'], [13, 'AE']] as $at => [$seller, $country]) {
            DB::table('products')->insert(['id' => 20 + $at, 'name' => 'Sold by a seller', 'added_by' => 'seller', 'user_id' => $seller, 'status' => 1, 'request_status' => 1, 'storefront_country' => $country]);
        }
        $listed = fn (): array => Seller::approved()->sellsInCurrentStorefront()->orderBy('id')->pluck('id')->all();

        $this->serveRequestFrom('SA');
        $this->assertSame([11, 12, 13, 14], $listed(), 'one shop for all: as it was');

        $this->switchStorefrontsOn();
        $this->serveRequestFrom('SA');
        $this->assertSame([11, 12, 14], $listed(), 'who has no product yet is listed as before');

        $this->serveRequestFrom('AE');
        $this->assertSame([12, 13, 14], $listed());
    }

    public function test_an_unbound_request_for_a_panel_or_a_seller_api_still_sees_every_country(): void
    {
        $this->switchStorefrontsOn();

        foreach (['/admin/products/list', '/vendor/products/list', '/seller/dashboard', '/api/v2/seller/products/list', '/api/v3/seller/products/list'] as $uri) {
            $this->serveAsHttpRequest($uri . '?storefront=AE');
            $this->assertSame([1, 2, 3], $this->visibleProductIds(), $uri);
        }
    }

    /**
     * A1-11: a webhook, a payment callback and the platform admin API are never narrowed to the default market.
     *
     * A provider or a gateway calls back about work of whichever market the work belongs to, and it names the record rather than the market.
     * Narrowed to the default market, such a call would read the catalogue of Saudi Arabia while settling a Kuwaiti shipment -- it could fail
     * to find the very rows it was called about. Each of these answered the default market's catalogue until the list of cross-country paths
     * was given their addresses.
     */
    public function test_a_webhook_a_callback_and_the_platform_api_see_every_country(): void
    {
        $this->switchStorefrontsOn();

        $addresses = [
            '/api/fulfillment-webhooks/torod_point/secret-token/status',
            '/api/myfatoorah/webhook',
            '/api/payments/account/7/webhook',
            '/api/delivery-syria/orders',
            '/api/platform-admin/v1/countries',
        ];

        foreach ($addresses as $uri) {
            $this->serveAsHttpRequest($uri);
            $this->assertSame([1, 2, 3], $this->visibleProductIds(), $uri);
        }
    }

    /** And the list must not have swallowed the storefront traffic it sits beside: `api/v1` is a market's own. */
    public function test_a_storefront_api_request_is_still_narrowed_to_the_market_it_asks_for(): void
    {
        $this->switchStorefrontsOn();

        $this->serveAsHttpRequest('/api/v1/products/latest?storefront=AE');

        $this->assertSame([2], $this->visibleProductIds());
    }

    public function test_the_bound_storefront_wins_over_what_the_address_says(): void
    {
        $this->switchStorefrontsOn();
        $this->serveAsHttpRequest('/products?storefront=AE');
        $this->serveRequestFrom('KW');

        $this->assertSame([3], $this->visibleProductIds());
    }

    public function test_while_storefronts_are_off_a_missing_or_broken_storefront_configuration_does_not_reach_the_catalog(): void
    {
        foreach ([null, ['storefronts' => ['enabled' => false, 'default_country' => 'XX', 'countries' => []]], ['storefronts' => ['enabled' => false]]] as $gcc) {
            config(['gcc' => $gcc]);

            $this->assertSame([1, 2, 3], $this->visibleProductIds());
        }
    }

    public function test_a_serialized_product_does_not_carry_its_country(): void
    {
        $this->buildProductRelationTables();

        $this->assertArrayNotHasKey('storefront_country', Product::query()->findOrFail(2)->toArray());
        $this->assertSame('AE', Product::query()->findOrFail(2)->storefront_country);
    }

    public function test_the_migration_run_again_changes_nothing(): void
    {
        $migration = require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php');

        $migration->up();

        $this->assertSame('SA', DB::table('products')->where('id', 1)->value('storefront_country'));
        $this->assertSame('AE', DB::table('products')->where('id', 2)->value('storefront_country'));
    }

    public function test_the_visibility_query_is_unchanged_while_storefronts_are_off_or_the_request_is_not_bound(): void
    {
        $this->serveRequestFrom('AE');
        $this->assertStringNotContainsString('storefront_country', Product::query()->active()->toSql());

        app()->forgetInstance(StorefrontContext::class);
        $this->switchStorefrontsOn();
        $this->assertStringNotContainsString('storefront_country', Product::query()->active()->toSql());
    }

    public function test_the_saudi_storefront_shows_the_products_that_exist_today(): void
    {
        $this->switchStorefrontsOn();
        $this->serveRequestFrom('SA');

        $this->assertSame([1], $this->visibleProductIds());
    }

    public function test_another_storefront_shows_only_its_own_products(): void
    {
        $this->switchStorefrontsOn();
        $this->serveRequestFrom('AE');

        $this->assertSame([2], $this->visibleProductIds());
    }

    public function test_each_country_keeps_its_own_price_and_stock_for_the_same_product(): void
    {
        $this->insertCatalogProduct(id: 4, name: 'Shared serum', price: 100, stock: 20);
        $this->insertCatalogProduct(id: 5, name: 'Shared serum', price: 120, stock: 2, country: 'AE');
        $this->switchStorefrontsOn();

        $this->serveRequestFrom('SA');
        $saudiCopy = Product::query()->active()->where('name', 'Shared serum')->toBase()->sole();

        $this->serveRequestFrom('AE');
        $emiratiCopy = Product::query()->active()->where('name', 'Shared serum')->toBase()->sole();

        $this->assertSame([4, 100.0, 20], [$saudiCopy->id, (float) $saudiCopy->unit_price, (int) $saudiCopy->current_stock]);
        $this->assertSame([5, 120.0, 2], [$emiratiCopy->id, (float) $emiratiCopy->unit_price, (int) $emiratiCopy->current_stock]);
    }

    /**
     * D1-05: no code path writes one country's catalogue price from another country's, and nothing converts between the copies.
     *
     * The criterion above proves the two copies HOLD their own figures. This one is about WRITES, which is the harder half and the one
     * the card's evidence line only ever asserted by absence ("no copy or sync tool exists; no test"). Repricing is driven through the
     * model, because every writer of a product -- the admin form, the two seller APIs, the bulk price operation, the marketplace
     * importers -- saves through it, so a model event, an observer or a "sync prices across markets" job added next month would be
     * caught here rather than discovered by a Kuwaiti customer paying a riyal price.
     *
     * The WHOLE ROW of every other market is compared rather than its price, so a sync tool that moved the stock, the name or the
     * status instead of the price would be caught by the same case.
     */
    public function test_repricing_one_markets_copy_writes_nothing_on_another_markets(): void
    {
        $this->giveTheCatalogThePriceColumnsAWriterWrites();
        $this->insertCatalogProduct(id: 4, name: 'Shared serum', price: 100, stock: 20);
        $this->insertCatalogProduct(id: 5, name: 'Shared serum', price: 120, stock: 2, country: 'AE');
        $this->insertCatalogProduct(id: 6, name: 'Shared serum', price: 9, stock: 7, country: 'KW');
        DB::table('products')->whereIn('id', [4, 5, 6])->update(['purchase_price' => 50, 'discount' => 5, 'discount_type' => 'flat']);
        $this->switchStorefrontsOn();
        $untouched = DB::table('products')->whereIn('id', [5, 6])->orderBy('id')->get()->map(fn (object $row) => (array) $row)->all();

        $this->serveRequestFrom('SA');
        // Without the `translate` eager load only: this world has no `translations` table, and what is under test is the WRITE path --
        // the model's events, observers and any sync a future change hangs off them -- not the reading of a translated name.
        $saudiCopy = Product::withoutGlobalScope('translate')->findOrFail(4);
        $saudiCopy->unit_price = 555;
        $saudiCopy->purchase_price = 400;
        $saudiCopy->discount = 90;
        $saudiCopy->current_stock = 1;
        $saudiCopy->save();

        $this->assertSame(555.0, (float) DB::table('products')->where('id', 4)->value('unit_price'), 'the catalogue really moved, or this test proves nothing');
        $this->assertSame(
            $untouched,
            DB::table('products')->whereIn('id', [5, 6])->orderBy('id')->get()->map(fn (object $row) => (array) $row)->all(),
            'another market\'s row changed when this one was repriced',
        );
    }

    /**
     * No auto-FX, as a guard with nothing tolerated: not one file of the application writes a product's price in the same file as a
     * currency converter.
     *
     * This is the clause the criterion states and the one a reading cannot establish, because the dangerous version of this feature is
     * easy to write and looks helpful -- take the Saudi price, convert it at today's rate, write it on the Kuwaiti copy -- and it turns
     * an operator's exchange-rate edit into a price change in six markets. The list is EMPTY and must stay empty; a file that needs
     * both has to be added here, where this docblock is read.
     */
    public function test_no_file_writes_a_product_price_in_the_same_file_as_a_currency_converter(): void
    {
        $this->assertSame([], $this->sourceFilesNamingAll(["'unit_price' =>", 'usdToDefaultCurrency']));
        $this->assertSame([], $this->sourceFilesNamingAll(["'unit_price' =>", 'defaultCurrencyToUsd']));
        $this->assertNotSame([], $this->sourceFilesNamingAll(["'unit_price' =>"]), 'the scan found no price writer at all, so the two empty answers above mean nothing');
    }

    /**
     * And the copy tool the card says does not exist: a sync between markets has to read a price and name the market column, so the
     * files that do both are the only place one could live. They are listed here, and each writes or reads a product of ONE market. The
     * channel dispatch's materializer stamps the order with the market of the marketplace ACCOUNT the order came from and writes each
     * line's price from that marketplace's own order line, so it reads no other market's price and converts nothing.
     *
     * `Admin/Product/ProductController` was the ninth until the clearance check moved off it. Its only mention of a product price was
     * `$minimumPrice = $product['unit_price']` inside `updateStockClearanceProduct()`, one of three byte-identical copies of that method,
     * which now lives once on `StockClearanceProductService` -- a file that names no market column, so nothing joined this list in its
     * place. The controller still names `storefront_country`, and names no price at all.
     *
     * `ProductCopyToCountry` is the one file on this list that really does copy a product from one market to another, and it is here
     * deliberately:
     * `ProductCopyToCountry` names the market column because it WRITES the target country on the new row, and it names the price columns
     * because it writes them to ZERO -- `NOT_CARRIED` holds `unit_price`, `purchase_price` and `discount` at 0, which is the opposite of
     * the dangerous feature this register exists to catch. No rate is read, no source price is carried, and
     * `ProductCopyToCountryTest::test_the_copy_carries_no_stock_and_no_price` is the measurement of that. It joined this list in round 12
     * when the copy stopped carrying the selling company, which added the market column's own constant to the file.
     *
     * `M5aznProductImporter` joined in round 17, when the importer stopped creating a Kuwaiti warehouse's item as a SAUDI
     * product (C-01). It names both columns for two unrelated reasons and neither is a sync: the price it writes is M5AZN's OWN retail
     * price, read off the provider's payload and put into the platform's stored units by `ProviderCurrency::toStored()`, and the market it
     * writes is the one the CONNECTION serves, read by `ProviderStorefrontCountry`. So it reads no product of ours in any market and
     * carries no price from one market to another. `toStored()` does apply a rate under `multi_currency`, and it is the only rate here: the
     * supplier's currency into the platform's stored one, which an import has to do whatever markets exist. `M5aznImporterCodeScopeTest`
     * measures both halves, including that the country the clash check asked is the country the row is written with.
     *
     * `TabbyProvider` reads no product. `unit_price` is the name of a field of the order Tabby is told about, filled from the lines of one stored
     * payment, and the market of the company's account chooses which of Tabby's two regional addresses is asked.
     *
     * `PlatformOwnProducts` is the phone's page for the platform's own products (F-036). It names the market column to find the products of ONE market
     * and to write the market of a new draft, and the price in two places: the draft is written at ZERO, and a product whose price is zero cannot be
     * shown to customers from there. It carries no price anywhere and converts none; `OwnProductsFromThePhoneTest` measures both.
     *
     * The three producers of `SellerIntelligence` READ the price of a product and the market it stands in, so that what a warning says is at stake is
     * summed for each market in its own money. They write no product at all.
     *
     * `ProductTrailObserver` writes no product either. It puts what was changed on one product, its price among them, into the audit trail, under the
     * market that product stands in.
     */
    public function test_the_files_that_name_both_a_product_price_and_the_market_column_are_the_ones_on_record(): void
    {
        $this->assertSame([
            'app/Http/Controllers/RestAPI/v3/seller/OrderController.php',
            'app/Http/Requests/ProductAddRequest.php',
            'app/Models/Product.php',
            'app/Observers/ProductTrailObserver.php',
            'app/Services/Catalog/ProductCopyToCountry.php',
            'app/Services/Fulfillment/Providers/M5azn/M5aznProductImporter.php',
            'app/Services/Odoo/StockAndOrders/Orders/SalesOfTheShop.php',
            'app/Services/Odoo/Trade/RecordsTradeEvents.php',
            'app/Services/Payments/Bnpl/Providers/TabbyProvider.php',
            'app/Services/PlatformAdmin/Management/PlatformOwnProducts.php',
            'app/Services/ProductService.php',
            'app/Services/SellerIntelligence/Producers/InventoryRiskProducer.php',
            'app/Services/SellerIntelligence/Producers/PricingRiskProducer.php',
            'app/Services/SellerIntelligence/Producers/StaleInventoryProducer.php',
            'app/Services/Wholesale/WholesalePrices.php',
            'app/Utils/OrderManager.php',
        ], $this->sourceFilesNamingAll(['unit_price', 'storefront_country']));
    }

    /**
     * The price columns a real writer writes, which the catalogue fixture of this file does not carry.
     *
     * `BuildsStorefrontCatalog` builds the narrowest `products` table the visibility tests need -- a name, a price and a stock level --
     * and a WRITE through the model touches the rest. Added here rather than in the shared trait, which seven other worlds build on,
     * and taken from `BuildsProductCatalog`, where the same columns are already declared at the precision the migrations give them.
     */
    private function giveTheCatalogThePriceColumnsAWriterWrites(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('purchase_price', 40, 20)->default(0);
            $table->string('discount')->default(0);
            $table->string('discount_type')->default('flat');
            $table->timestamps();
        });
    }

    /**
     * Every PHP file of the application whose text holds all of these, relative to the project root and sorted.
     *
     * The scan asserts its own reach, because a scan that read nothing would make an "is empty" assertion pass by finding no file.
     *
     * @param list<string> $needles
     * @return list<string>
     */
    private function sourceFilesNamingAll(array $needles): array
    {
        $found = [];
        $read = 0;

        foreach (['app', 'Modules', 'routes'] as $directory) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($directory))) as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $read++;
                $source = (string) file_get_contents($file->getPathname());
                foreach ($needles as $needle) {
                    if (!str_contains($source, $needle)) {
                        continue 2;
                    }
                }
                $found[] = str_replace(base_path() . '/', '', $file->getPathname());
            }
        }

        $this->assertGreaterThan(2000, $read, 'the scan read almost no file, so it proves nothing');
        sort($found);

        return $found;
    }

    public function test_the_other_visibility_rules_still_apply_inside_a_storefront(): void
    {
        DB::table('products')->where('id', 2)->update(['status' => 0]);
        $this->switchStorefrontsOn();
        $this->serveRequestFrom('AE');

        $this->assertSame([], $this->visibleProductIds());
    }

    public function test_before_the_migration_runs_the_saudi_storefront_serves_what_it_always_served(): void
    {
        $this->removeStorefrontCountryColumn();
        $this->switchStorefrontsOn();
        $this->serveRequestFrom('SA');

        $this->assertSame([1, 2, 3], $this->visibleProductIds());
    }

    public function test_before_the_migration_runs_another_storefront_shows_nothing(): void
    {
        $this->removeStorefrontCountryColumn();
        $this->switchStorefrontsOn();
        $this->serveRequestFrom('AE');

        $this->assertSame([], $this->visibleProductIds());
    }

    public function test_a_late_migration_is_noticed_without_restarting_the_process(): void
    {
        $this->removeStorefrontCountryColumn();
        $this->switchStorefrontsOn();
        $this->serveRequestFrom('AE');
        $this->assertSame([], $this->visibleProductIds());

        $this->runStorefrontCountryMigration();
        DB::table('products')->where('id', 2)->update(['storefront_country' => 'AE']);
        StorefrontCatalog::flush();

        $this->assertSame([2], $this->visibleProductIds());
    }
}
