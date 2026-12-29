<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsApiConfigWorld;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\BuildsSellerWithdrawSchema;
use Tests\Support\BuildsStaffReportWorld;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\Support\BuildsTaxModuleWorld;
use Tests\Support\BuildsWhatAnAppReadsAsItStarts;
use Tests\Support\GrantsSellerMarkets;
use Tests\Support\ServesTheWorldOfATest;
use Tests\TestCase;

/**
 * The world the seller app's own test talks to: a shop with a product in Riyadh and one in Dubai, on a server, with the Emirates opened by an operator.
 *
 * What is asked here over HTTP is what `test/served_world` of the seller app asks through the app's own client. It is asked here too, so that a server that no
 * longer answers it is found in this repository's own suite.
 */
class TheSellerAppsWorldIsServedTest extends TestCase
{
    use ApprovesStorefrontTax;
    use BuildsApiConfigWorld;
    use BuildsSellerMarketWorld;
    use BuildsStorefrontLegalDocuments;
    use BuildsTaxModuleWorld;
    use BuildsWhatAnAppReadsAsItStarts;
    use GrantsSellerMarkets;
    use ServesTheWorldOfATest;

    private const RIYADH_PRODUCT = 811;

    private const DUBAI_PRODUCT = 812;

    /** What the app's own test signs in with. */
    private const EMAIL = 'seller-one@example.test';

    private const PASSWORD = 'password-of-the-test';

    /** What an operator turns on. The five new markets are closed in the configuration, so the Emirates are open by the record alone. */
    /** Each market keeps its own money, as in the customer app's world: a product of the Emirates is told in dirhams. */
    private const SWITCHES = [
        'GCC_STOREFRONTS_ENABLED' => 'true', 'GCC_LIFECYCLE_OPENS_A_MARKET' => 'true', 'GCC_SELLER_MARKET_SCOPES' => 'true', 'GCC_STOREFRONT_CURRENCY' => 'true',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->onlyWhereAWorldCanBeServed();

        $this->buildSellerMarketWorld();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->createTheDigitalCatalogueTables();
        Schema::drop('system_tax_setups');
        $this->createTaxModuleTables();
        $this->createTheSellerCentreTables();
        $this->insertSellerProduct(id: self::RIYADH_PRODUCT, sellerId: self::SELLER, market: 'SA', stock: 4, unitPrice: 12);
        $this->insertSellerProduct(id: self::DUBAI_PRODUCT, sellerId: self::SELLER, market: 'AE', stock: 7, unitPrice: 30);
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');

        $this->giveTheSellerAPassword();
        $this->addWhatTheConfigAnswerReads();
        $this->theThreeWaysToPayTheAnswerReports();
        $this->addWhatTheInstallerWrites();
        $this->addWhatTheFirstPagesOfTheShopRead();

        $this->buildStorefrontLegalDocumentsTable();
        $this->publishRequiredLegalDocuments(country: 'AE', activated: false);
        $this->approveNoTaxFor('AE');
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: 'storefront_lifecycle_');
        config(['gcc.storefronts.enabled' => true]);
        app(StorefrontLifecycle::class)->markReady(country: 'AE', by: 'The operator of the test', reason: 'The world of the seller app');
        app(StorefrontLifecycle::class)->activate(country: 'AE', by: 'The operator of the test', reference: 'The world of the seller app', reason: 'The world of the seller app');
    }

    /** The orders, the sales and the withdrawals of a shop that has none yet, and the installer's word that it may sell at its till. */
    private function addWhatTheFirstPagesOfTheShopRead(): void
    {
        $books = new class {
            use BuildsSellerWithdrawSchema;
            use BuildsStaffReportWorld;

            public function orders(): void
            {
                $this->buildStaffReportTables();
            }

            public function withdrawals(): void
            {
                $this->buildSellerWithdrawSchema();
            }
        };
        $this->borrowTheTablesOf(fn () => $books->orders());
        $this->borrowTheTablesOf(fn () => $books->withdrawals());
        (require database_path('migrations/2025_05_27_202411_create_vendor_withdraw_method_infos_table.php'))->up();
        Schema::table('sellers', static fn (Blueprint $table) => $table->boolean('pos_status')->default(0));
        DB::table('sellers')->where('id', self::SELLER)->update(['pos_status' => 1]);
        foreach (['USD' => ['US dollar', '$', '0.2667'], 'AED' => ['UAE dirham', 'AED', '0.98']] as $code => [$name, $symbol, $rate]) {
            DB::table('currencies')->insert(['name' => $name, 'symbol' => $symbol, 'code' => $code, 'exchange_rate' => $rate, 'status' => 1]);
        }
        foreach (['seller_pos' => 1, 'seller_registration' => 1, 'product_brand' => 1, 'digital_product' => 1, 'stock_limit' => 5, 'decimal_point_settings' => 2, 'currency_model' => 'single_currency'] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => (string) $value]);
        }
    }

    protected function tearDown(): void
    {
        $this->dropTheSellerCentreTables();
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_the_world_is_kept(): void
    {
        $folder = $this->keepThisWorld(self::SWITCHES);

        $this->assertFileExists($folder . '/world.sqlite');
        $this->assertStringContainsString('GCC_SELLER_MARKET_SCOPES=true', (string) file_get_contents($folder . '/server.env'));
    }

    public function test_the_shop_reads_and_adds_products_in_the_market_the_app_names(): void
    {
        $address = $this->serveTheWorldIn($this->keepThisWorld(self::SWITCHES));

        $this->assertSame([self::DUBAI_PRODUCT], $this->productsOf($address, 'AE'));
        $this->assertSame([self::RIYADH_PRODUCT], $this->productsOf($address, 'SA'));

        $added = $this->askTheServedWorld($address . '/api/v3/seller/products/add', $this->asTheShopIn('AE'), $this->addProductBody(['currency' => 'AED']));
        $this->assertSame(200, $added['status'], json_encode($added['body']));

        $this->assertCount(2, $this->productsOf($address, 'AE'), 'the product is the Emirates\'');
        $this->assertSame([self::RIYADH_PRODUCT], $this->productsOf($address, 'SA'), 'and is not Saudi Arabia\'s');
    }

    /** The app's test signs in as a seller does, which leaves the shop's wallet row behind. */
    private function giveTheSellerAPassword(): void
    {
        Schema::table('sellers', function (Blueprint $table): void {
            $table->string('email')->nullable();
            $table->string('password')->nullable();
        });
        DB::table('sellers')->where('id', self::SELLER)->update(['email' => self::EMAIL, 'password' => Hash::make(self::PASSWORD)]);

        Schema::create('seller_wallets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            foreach (['withdrawn', 'commission_given', 'total_earning', 'pending_withdraw', 'delivery_charge_earned', 'collected_cash'] as $amount) {
                $table->decimal($amount, 40, 20)->default(0);
            }
            $table->timestamps();
        });
    }

    /** @return list<int> */
    private function productsOf(string $address, string $market): array
    {
        $list = $this->askTheServedWorld($address . '/api/v3/seller/products/' . self::SELLER . '/all-products?limit=10&offset=1', $this->asTheShopIn($market));
        $this->assertSame(200, $list['status'], json_encode($list['body']));

        return array_map(static fn (array $product): int => (int) $product['id'], $list['body']['products']);
    }

    /** @return array<string, string> */
    private function asTheShopIn(string $market): array
    {
        return ['Authorization' => 'Bearer ' . self::SELLER_TOKEN, StorefrontResolver::HEADER => $market];
    }
}
