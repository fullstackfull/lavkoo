<?php

namespace Tests\Feature\Catalogue;

use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Enums\Fulfillment\StockSource;
use App\Models\ProviderProductMapping;
use App\Models\SellerAutomationRun;
use App\Models\SellerBulkJob;
use App\Models\SellerPricingPolicy;
use App\Services\Fulfillment\FieldMapStore;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Providers\M5azn\M5aznFieldMaps;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SellsOneProductInTwoMarkets;
use Tests\TestCase;

/**
 * Every writer of a price changes only the row it names (axis-b:52), each driven at its own door until it has written.
 *
 * `OnePriceWriteTouchesOneRowTest` reads every statement in the application that writes a price and `APriceWriteReachesOneMarketsCopyOnlyTest`
 * drives the four stock doors. Here the nine writers of a price succeed, one after another, over one world: a shop that sells one product and one
 * downloadable product in Saudi Arabia and in Kuwait, the copies of each alike in everything a careless WHERE could match -- the seller, the
 * variant, the file.
 *
 *     the operator's form          POST admin/products/update/{id}
 *     the seller's form            POST vendor/products/update/{id}
 *     the seller app, older API    PUT  api/v2/seller/products/update/{id}
 *     the seller app               PUT  api/v3/seller/products/update/{id}
 *     the bulk price job           POST api/v3/seller/seller-center/bulk-jobs/price, and the job it queues
 *     a rule of the shop           POST api/v3/seller/seller-center/automation/rules, and the sweep that runs it
 *     the operator's sheet         POST admin/products/bulk-import
 *     the seller's sheet           POST vendor/products/bulk-import
 *     a supplier's retail price    fulfillment:sync m5azn
 *
 * What is compared is not the other copy alone but the WHOLE of `products` and of `digital_product_variations` apart from the row that was named,
 * column by column: a writer that reached a third row would have changed a price nobody named just as well. And each case first asserts that the
 * named row took its new price, because a refused form leaves every row as it was.
 */
class EveryPriceWriterChangesOnlyTheRowItNamesTest extends TestCase
{
    use SellsOneProductInTwoMarkets;

    private const FILE_IN_SAUDI_ARABIA = 9201;

    private const FILE_IN_KUWAIT = 9202;

    private const SUPPLIER = 'https://m5azn.com';

    protected function setUp(): void
    {
        parent::setUp();

        $this->sellOneProductInTwoMarkets();
        $this->sellOneFileInTwoMarkets();
        $this->giveEveryCopyTheSameVariant();
    }

    protected function tearDown(): void
    {
        $this->dropTheSuppliersTables();
        Schema::dropIfExists('seller_automation_actions');
        Schema::dropIfExists('seller_pricing_policies');
        $this->dropTheTwoMarkets();

        parent::tearDown();
    }

    // ---- the forms --------------------------------------------------------------------------------------------------------------

    /** @return array<string, array{string, int, string, float}> the form, the copy it names, what is typed there and what that is stored as */
    public static function everyFormInEitherMarket(): array
    {
        return self::inEitherMarket(['admin', 'vendor', 'v2', 'v3'], self::IN_SAUDI_ARABIA, self::IN_KUWAIT);
    }

    /** @return array<string, array{string, int, string, float}> the older API has no digital variants */
    public static function everyFormOfAFileInEitherMarket(): array
    {
        return self::inEitherMarket(['admin', 'vendor', 'v3'], self::FILE_IN_SAUDI_ARABIA, self::FILE_IN_KUWAIT);
    }

    /**
     * @param list<string> $forms
     * @return array<string, array{string, int, string, float}>
     */
    private static function inEitherMarket(array $forms, int $saudiCopy, int $kuwaitiCopy): array
    {
        $cases = [];
        foreach ($forms as $form) {
            $cases[$form . ', the saudi copy'] = [$form, $saudiCopy, '90', 90 / self::RIYALS_TO_THE_BASE];
            $cases[$form . ', the kuwaiti copy'] = [$form, $kuwaitiCopy, '8.125', 8.125];
        }

        return $cases;
    }

    #[DataProvider('everyFormInEitherMarket')]
    public function test_a_saved_form_changes_only_the_product_it_names(string $form, int $product, string $typed, float $stored): void
    {
        $others = $this->theCatalogueWithout($product);

        $this->editThrough($form, $product, ['unit_price' => $typed] + $this->oneSize($typed));

        $this->assertStoredAmount($stored, $this->stored($product)->unit_price, $form . ' was typed ' . $typed);
        $this->assertStoredAmount($stored, $this->storedVariantPrice($product), $form . ' was typed ' . $typed . ' for a size');
        $this->assertSame($others, $this->theCatalogueWithout($product), $form . ' wrote a row it did not name');
    }

    #[DataProvider('everyFormOfAFileInEitherMarket')]
    public function test_a_saved_form_changes_only_the_files_of_the_product_it_names(string $form, int $product, string $typed, float $stored): void
    {
        $others = $this->theCatalogueWithout($product);
        $theFileItHadAndANewOne = [
            'extensions_options_pdf' => ['Large', 'Small'],
            'digital_product_variant_key' => ['pdf_large' => 'pdf-Large', 'pdf_small' => 'pdf-Small'],
            'digital_product_sku' => ['pdf_large' => 'SKU-PDF', 'pdf_small' => 'SKU-SMALL'],
            'digital_product_price' => ['pdf_large' => $typed, 'pdf_small' => $typed],
        ];

        $this->editThrough($form, $product, ['unit_price' => $typed] + $theFileItHadAndANewOne + $this->oneDigitalFile($typed));

        $prices = DB::table('digital_product_variations')->where('product_id', $product)->orderBy('id')->pluck('price', 'variant_key');
        $this->assertSame(['pdf-Large', 'pdf-Small'], $prices->keys()->all());
        foreach ($prices as $file => $price) {
            // The app reads and posts the figure a file's row holds, so there no rate stands between the two in any market.
            $this->assertStoredAmount($form === 'v3' ? (float) $typed : $stored, $price, $form . ' was typed ' . $typed . ' for ' . $file);
        }
        $this->assertStoredAmount($stored, $this->stored($product)->unit_price, $form . ' was typed ' . $typed);
        $this->assertSame($others, $this->theCatalogueWithout($product), $form . ' wrote a row it did not name');
    }

    // ---- what a shop runs over many products --------------------------------------------------------------------------------------

    /** @return array<string, array{int}> */
    public static function eitherCopy(): array
    {
        return ['the saudi copy' => [self::IN_SAUDI_ARABIA], 'the kuwaiti copy' => [self::IN_KUWAIT]];
    }

    #[DataProvider('eitherCopy')]
    public function test_the_bulk_price_job_changes_only_the_products_it_was_given(int $product): void
    {
        $others = $this->theCatalogueWithout($product);

        $this->sellerApi('post', 'seller-center/bulk-jobs/price', ['product_ids' => [$product], 'mode' => 'set', 'value' => 8.5])->assertSuccessful();

        $this->assertSame(SellerBulkJob::STATUS_COMPLETED, SellerBulkJob::query()->sole()->status);
        $this->assertStoredAmount(8.5, $this->stored($product)->unit_price, 'the job was given 8.5');
        $this->assertSame($others, $this->theCatalogueWithout($product), 'the job wrote a row it was not given');
    }

    /**
     * The decimals a figure of each market is kept to when it is worked out: a fils is a third one, and every other figure keeps the two it had.
     *
     * @return array<string, array{int, array<string, mixed>, float, float}> the copy, the job, and the price and the discount it leaves
     */
    public static function everyFigureTheBulkJobWorksOut(): array
    {
        $aTenthMore = ['mode' => 'increase_percent', 'value' => 10];
        $typed = ['mode' => 'set', 'value' => 8.5059, 'discount' => 1.2554, 'discount_type' => 'flat'];

        return [
            'a tenth more, in kuwait' => [self::IN_KUWAIT, $aTenthMore, 8.256, 0],
            'a tenth more, in saudi arabia' => [self::IN_SAUDI_ARABIA, $aTenthMore, 8.26, 0],
            'typed, in kuwait' => [self::IN_KUWAIT, $typed, 8.506, 1.255],
            'typed, in saudi arabia' => [self::IN_SAUDI_ARABIA, $typed, 8.51, 1.26],
        ];
    }

    /** @param array<string, mixed> $job */
    #[DataProvider('everyFigureTheBulkJobWorksOut')]
    public function test_the_bulk_price_job_keeps_the_decimals_of_the_products_own_money(int $product, array $job, float $price, float $discount): void
    {
        DB::table('products')->update(['unit_price' => 7.505]);

        $this->sellerApi('post', 'seller-center/bulk-jobs/price', ['product_ids' => [$product]] + $job)->assertSuccessful();

        $this->assertSame(SellerBulkJob::STATUS_COMPLETED, SellerBulkJob::query()->sole()->status);
        $this->assertStoredAmount($price, $this->stored($product)->unit_price, 'the job works out the price');
        $this->assertStoredAmount($discount, $this->stored($product)->discount, 'the job works out the discount');
    }

    /** With no money of a market in force the platform's own two decimals are kept, whichever market the product is in. */
    public function test_the_bulk_price_job_keeps_two_decimals_where_no_market_has_its_own_money(): void
    {
        config(['gcc.storefronts.currency.enabled' => false]);
        DB::table('products')->update(['unit_price' => 7.505]);

        $this->sellerApi('post', 'seller-center/bulk-jobs/price', ['product_ids' => [self::IN_KUWAIT], 'mode' => 'increase_percent', 'value' => 10])
            ->assertSuccessful();

        $this->assertStoredAmount(8.26, $this->stored(self::IN_KUWAIT)->unit_price, 'the job works out the price');
    }

    /** A floor is compared with the price a customer pays, to the fils: 7.504 less 1.250 is 6.254, and it is not below 6.254. */
    #[DataProvider('everyFloorOfAShop')]
    public function test_a_floor_of_the_shop_is_compared_to_the_decimals_of_the_products_own_money(string $floorOf, float $floor, bool $holds): void
    {
        $this->giveTheRulesATrail();
        DB::table('products')->whereIn('id', [self::IN_SAUDI_ARABIA, self::IN_KUWAIT])->update(['unit_price' => 7.504, 'variation' => json_encode([])]);
        if ($floorOf === 'the shop') {
            $this->giveTheShopAFloor($floor);
        }

        $this->sellerApi('post', 'seller-center/automation/rules', [
            'name' => 'Clear the shelf', 'trigger' => 'low_stock', 'trigger_settings' => ['threshold' => 1000], 'action' => 'set_discount',
            'action_settings' => [
                'discount_type' => 'flat', 'discount_value' => 1.25, 'min_price_after_discount' => $floorOf === 'the rule' ? $floor : 1,
            ],
            'scope' => ['product_ids' => [self::IN_KUWAIT]], 'status' => 'active', 'max_actions_per_run' => 25, 'cooldown_minutes' => 60,
        ])->assertCreated();
        $this->artisan('seller:run-automation')->assertSuccessful();

        $this->assertStoredAmount($holds ? 1.25 : 0, $this->stored(self::IN_KUWAIT)->discount, 'a price of 6.254 against a floor of ' . $floor);
    }

    /** @return array<string, array{string, float, bool}> */
    public static function everyFloorOfAShop(): array
    {
        return [
            'the rule\'s own, met' => ['the rule', 6.254, true], 'the rule\'s own, missed' => ['the rule', 6.255, false],
            'the shop\'s, met' => ['the shop', 6.254, true], 'the shop\'s, missed' => ['the shop', 6.255, false],
        ];
    }

    /** A rule prices by a discount: `set_discount` is the one action that moves what a customer pays. */
    #[DataProvider('eitherCopy')]
    public function test_a_rule_of_the_shop_discounts_only_the_products_it_is_pointed_at(int $product): void
    {
        $this->giveTheRulesATrail();
        // A trigger reads the shelf of a product that has no variants, and both copies are on the shelf it would match.
        DB::table('products')->whereIn('id', [self::IN_SAUDI_ARABIA, self::IN_KUWAIT])->update(['variation' => json_encode([])]);
        $others = $this->theCatalogueWithout($product);

        $this->sellerApi('post', 'seller-center/automation/rules', [
            'name' => 'Clear the shelf', 'trigger' => 'low_stock', 'trigger_settings' => ['threshold' => 1000],
            'action' => 'set_discount', 'action_settings' => ['discount_type' => 'flat', 'discount_value' => 1.25, 'min_price_after_discount' => 1],
            'scope' => ['product_ids' => [$product]], 'status' => 'active', 'max_actions_per_run' => 25, 'cooldown_minutes' => 60,
        ])->assertCreated();
        $this->artisan('seller:run-automation')->assertSuccessful();

        $this->assertSame(SellerAutomationRun::OUTCOME_APPLIED, SellerAutomationRun::query()->sole()->outcome);
        $this->assertStoredAmount(1.25, $this->stored($product)->discount, 'the rule takes 1.25 off');
        $this->assertSame($others, $this->theCatalogueWithout($product), 'the rule wrote a row it was not pointed at');
    }

    // ---- the sheets --------------------------------------------------------------------------------------------------------------

    /** @return array<string, array{string, string, float, float}> the panel, the market, what the sheet says and what that is stored as */
    public static function everySheetInEitherMarket(): array
    {
        $cases = [];
        foreach (['adminPanel', 'vendorPanel'] as $panel) {
            $cases[$panel . ', into saudi arabia'] = [$panel, 'SA', 90.0, 90 / self::RIYALS_TO_THE_BASE];
            $cases[$panel . ', into kuwait'] = [$panel, 'KW', 8.125, 8.125];
        }

        return $cases;
    }

    /** The sheet names the product both markets already sell, and it is a product of its own all the same. */
    #[DataProvider('everySheetInEitherMarket')]
    public function test_a_sheet_adds_its_own_products_and_changes_none(string $panel, string $market, float $price, float $stored): void
    {
        $this->theShopWorksIn($market);
        $before = $this->theCatalogueWithout();

        $imported = $this->importThrough($panel, ['name' => 'Product ' . self::IN_KUWAIT, 'unit_price' => $price], fields: $panel === 'adminPanel'
            ? [StorefrontCatalog::COLUMN => $market]
            : []);

        $this->assertSame($market, $imported->{StorefrontCatalog::COLUMN});
        $this->assertStoredAmount($stored, $imported->unit_price, 'the sheet says ' . $price);
        $this->assertSame($before, $this->theCatalogueWithout((int) $imported->id), 'the sheet wrote a row that was already there');
    }

    // ---- the supplier -----------------------------------------------------------------------------------------------------------

    #[DataProvider('eitherCopy')]
    public function test_a_suppliers_retail_price_changes_only_the_product_it_is_mapped_to(int $product): void
    {
        $this->takeAProductFromTheSupplier(product: $product, variant: '');
        $others = $this->theCatalogueWithout($product);
        $before = $this->stored($product)->unit_price;

        $this->theSupplierAsks(['price' => 45, 'quantity' => 4]);

        $this->assertNotEquals((float) $before, (float) $this->stored($product)->unit_price, 'the price did not follow the supplier');
        $this->assertSame($others, $this->theCatalogueWithout($product), 'the supplier\'s price reached a product that is not mapped to it');
    }

    /** A product with variants keeps the supplier's price on the variant, which is another statement and another column. */
    #[DataProvider('eitherCopy')]
    public function test_a_suppliers_retail_price_of_a_variant_changes_only_the_product_it_is_mapped_to(int $product): void
    {
        $this->takeAProductFromTheSupplier(product: $product, variant: 'S');
        $others = $this->theCatalogueWithout($product);
        $before = $this->storedVariantPrice($product);

        $this->theSupplierAsks(['variants' => [['sku' => 'SKU-S', 'name' => 'S', 'qty' => 4, 'price' => 45]]]);

        $this->assertNotEquals($before, $this->storedVariantPrice($product), 'the price of the variant did not follow the supplier');
        $this->assertSame($others, $this->theCatalogueWithout($product), 'the supplier\'s price reached a product that is not mapped to it');
    }

    // ---- the world --------------------------------------------------------------------------------------------------------------

    private function sellOneFileInTwoMarkets(): void
    {
        foreach ([self::FILE_IN_SAUDI_ARABIA => ['SA', 20], self::FILE_IN_KUWAIT => ['KW', 7.5]] as $id => [$market, $price]) {
            $this->insertSellerProduct(id: $id, sellerId: self::SELLER, market: $market, stock: 5, unitPrice: $price);
            DB::table('digital_product_variations')->insert([
                'product_id' => $id, 'variant_key' => 'pdf-Large', 'sku' => 'SKU-PDF', 'price' => $price,
            ]);
        }
        DB::table('products')->whereIn('id', [self::FILE_IN_SAUDI_ARABIA, self::FILE_IN_KUWAIT])->update([
            'product_type' => 'digital', 'digital_product_type' => 'ready_after_sell', 'thumbnail' => 'product.webp',
            'images' => json_encode([['image_name' => 'product.webp', 'storage' => 'public']]),
        ]);
    }

    private function giveEveryCopyTheSameVariant(): void
    {
        foreach ([self::IN_SAUDI_ARABIA, self::IN_KUWAIT] as $id) {
            $variant = ['type' => 'S', 'price' => (float) $this->stored($id)->unit_price, 'sku' => 'SKU-S', 'qty' => 5];
            DB::table('products')->where('id', $id)->update(['variation' => json_encode([$variant])]);
        }
    }

    private function giveTheShopAFloor(float $price): void
    {
        Schema::create('seller_pricing_policies', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('updated_by_staff_id')->nullable();
            $table->decimal('min_margin_percent', 8, 2)->nullable();
            $table->decimal('min_price', 24, 3)->nullable();
            $table->boolean('enforce')->default(true);
            $table->timestamps();
        });
        SellerPricingPolicy::query()->create(['seller_id' => self::SELLER, 'min_price' => $price, 'enforce' => true]);
    }

    /** What the engine writes down about each thing a rule did: it applies nothing it cannot write down. */
    private function giveTheRulesATrail(): void
    {
        Schema::dropIfExists('seller_automation_actions');
        Schema::create('seller_automation_actions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('run_id');
            $table->unsignedBigInteger('rule_id');
            $table->unsignedBigInteger('seller_id');
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->string('subject_label')->nullable();
            $table->string('action');
            $table->string('status');
            $table->string('reason')->nullable();
            $table->longText('before')->nullable();
            $table->longText('after')->nullable();
            $table->timestamp('reverted_at')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();
        });
    }

    /** The product is one the supplier sends and prices, mapped to the supplier's own number as an approved import leaves it. */
    private function takeAProductFromTheSupplier(int $product, string $variant): void
    {
        foreach ($this->theSuppliersMigrations() as $migration) {
            $migration->up();
        }
        FulfillmentSchema::flush();
        if ($variant === '') {
            DB::table('products')->update(['variation' => json_encode([])]);
        }

        Http::preventStrayRequests();
        config(['fulfillment.enabled' => true, 'fulfillment.currency' => 'SAR']);
        app(ProviderConnectionManager::class)->save(
            provider: ProviderCode::M5azn,
            enabled: true,
            baseUrl: null,
            settings: [
                'dry_run' => false, 'product_sync_enabled' => true, 'import_enabled' => true, 'default_category_id' => 5,
                'price_policy' => 'supplier_retail',
            ],
            secrets: ['email' => 'seller@example.test', 'password' => 'not-a-real-one'],
        );
        ProviderProductMapping::create([
            'provider' => ProviderCode::M5azn->value, 'product_id' => $product, 'variant_key' => $variant, 'external_id' => '1947201',
            'external_variant_id' => $variant === '' ? '' : 'SKU-S', 'external_name' => 'Serum', 'status' => MappingStatus::Approved,
            'stock_source' => StockSource::ProviderSync, 'approved_at' => now(),
        ]);
    }

    /**
     * The supplier's list answers this for the product, and the scheduled sync runs.
     *
     * @param array<string, mixed> $figures
     */
    private function theSupplierAsks(array $figures): void
    {
        $listed = ['id' => 1947201, 'name' => 'Serum'] + $figures;
        $fields = app(FieldMapStore::class);
        $fields->save(ProviderCode::M5azn, M5aznFieldMaps::CATALOG, [
            'id' => 'id', 'name' => 'name', 'stock' => 'quantity', 'retail_price' => 'price', 'variants' => 'variants', 'variant_sku' => 'sku',
            'variant_name' => 'name', 'variant_stock' => 'qty', 'variant_retail_price' => 'price',
        ], 'data');
        $unresolved = $fields->verify(ProviderCode::M5azn, M5aznFieldMaps::CATALOG, [$listed], M5aznFieldMaps::REQUIRED[M5aznFieldMaps::CATALOG]);
        $this->assertSame([], $unresolved);
        Http::fake([
            self::SUPPLIER . '/api/v1/auth/login' => Http::response(['success' => true, 'data' => ['accessToken' => $this->aTokenOfTheSupplier()]]),
            self::SUPPLIER . '/api/v1/seller/myproductlist*' => Http::response(['success' => true, 'data' => [$listed]]),
        ]);

        $this->artisan('fulfillment:sync', ['provider' => 'm5azn', '--only' => 'products'])->assertSuccessful();
    }

    private function aTokenOfTheSupplier(): string
    {
        $part = static fn (array $data): string => rtrim(strtr(base64_encode((string) json_encode($data)), '+/', '-_'), '=');

        return $part(['typ' => 'JWT', 'alg' => 'RS256']) . '.' . $part(['sub' => '1', 'exp' => now()->addYear()->getTimestamp()]) . '.signature';
    }

    /** @return list<object> */
    private function theSuppliersMigrations(): array
    {
        return array_map(static fn (string $file): object => require database_path('migrations/' . $file), [
            '2026_11_05_100000_create_provider_fulfillment_tables.php',
            '2026_11_05_100100_add_fulfillment_provider_to_products_table.php',
        ]);
    }

    private function dropTheSuppliersTables(): void
    {
        foreach ($this->theSuppliersMigrations() as $migration) {
            $migration->down();
        }
        Schema::dropIfExists('integration_settings');
        FulfillmentSchema::flush();
    }

    /**
     * Every price in the catalogue apart from those of the product a writer names, column by column.
     *
     * @return array{products: list<array<string, mixed>>, digital_product_variations: list<array<string, mixed>>}
     */
    private function theCatalogueWithout(?int $product = null): array
    {
        $rows = static fn (string $table, string $key): array => DB::table($table)
            ->when($product !== null, static fn ($query) => $query->where($key, '!=', $product))
            ->orderBy('id')
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();

        return ['products' => $rows('products', 'id'), 'digital_product_variations' => $rows('digital_product_variations', 'product_id')];
    }
}
