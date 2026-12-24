<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\Support\BuildsTaxModuleWorld;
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
    use BuildsSellerMarketWorld;
    use BuildsStorefrontLegalDocuments;
    use BuildsTaxModuleWorld;
    use GrantsSellerMarkets;
    use ServesTheWorldOfATest;

    private const RIYADH_PRODUCT = 811;

    private const DUBAI_PRODUCT = 812;

    /** What the app's own test signs in with. */
    private const EMAIL = 'seller-one@example.test';

    private const PASSWORD = 'password-of-the-test';

    /** What an operator turns on. The five new markets are closed in the configuration, so the Emirates are open by the record alone. */
    private const SWITCHES = ['GCC_STOREFRONTS_ENABLED' => 'true', 'GCC_LIFECYCLE_OPENS_A_MARKET' => 'true', 'GCC_SELLER_MARKET_SCOPES' => 'true'];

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

        $this->buildStorefrontLegalDocumentsTable();
        $this->publishRequiredLegalDocuments(country: 'AE', activated: false);
        $this->approveNoTaxFor('AE');
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: 'storefront_lifecycle_');
        config(['gcc.storefronts.enabled' => true]);
        app(StorefrontLifecycle::class)->markReady(country: 'AE', by: 'The operator of the test', reason: 'The world of the seller app');
        app(StorefrontLifecycle::class)->activate(country: 'AE', by: 'The operator of the test', reference: 'The world of the seller app', reason: 'The world of the seller app');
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

        $added = $this->askTheServedWorld($address . '/api/v3/seller/products/add', $this->asTheShopIn('AE'), $this->addProductBody());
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
