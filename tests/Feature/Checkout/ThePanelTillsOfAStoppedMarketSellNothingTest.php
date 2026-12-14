<?php

namespace Tests\Feature\Checkout;

use App\Services\Checkout\PointOfSaleSaleRule;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use App\Services\Storefront\StorefrontLifecycle;
use Tests\Support\BuildsPosSchema;
use Tests\Support\Concurrency\PosOperations;
use Tests\Support\BuildsStorefrontDecisionTables;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\ApprovesStorefrontTax;
use Tests\TestCase;

/**
 * The other two tills of I2-09: the ADMIN panel's and the VENDOR panel's, each posting to its own place-order route while the market of
 * the goods on the counter may not sell.
 *
 * {@see TheTillOfAStoppedMarketSellsNothingTest} drives the seller app's till, which is an API route. The panels are the two creators the
 * criterion names beside it, and until now the only evidence that they obey the rule was that deleting their call turns another file's
 * tests red. That is coverage, not the behaviour: a panel till could call the rule and ignore its answer, or refuse after taking the stock.
 * So each is driven here through the route its own JavaScript posts to, with the same three assertions that make a refusal safe on a money
 * path -- no order, no order line, no stock taken -- and the three states that must still sell: the default market, goods that name no
 * market, and the rule switched off.
 */
class ThePanelTillsOfAStoppedMarketSellNothingTest extends TestCase
{
    use ApprovesStorefrontTax;
    use BuildsPosSchema;
    use BuildsStorefrontDecisionTables;
    use RestoresLanguageFiles;

    private const PRODUCT = 801;

    private const VENDOR = 7;

    private const STOCK = 10;

    private const MARKET = 'KW';

    /** @return array<string, array{string}> */
    public static function tills(): array
    {
        return ['the admin panel' => ['admin'], 'the vendor panel' => ['vendor']];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->createPosStoreTables();
        $this->addTheMarketColumn();

        DB::table('sellers')->insert(['id' => self::VENDOR, 'f_name' => 'Vendor', 'status' => 'approved', 'pos_status' => 1]);
        DB::table('shops')->insert(['id' => 2, 'seller_id' => self::VENDOR, 'author_type' => 'vendor', 'name' => 'Vendor shop']);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    /** The shipped migration, so the column the rule reads is the column the platform gets. */
    private function addTheMarketColumn(): void
    {
        if (!Schema::hasColumn('products', StorefrontCatalog::COLUMN)) {
            (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        }

        StorefrontCatalog::flush();
    }

    private function stockTheCounter(string $market, string $till): void
    {
        DB::table('products')->insert([
            'id' => self::PRODUCT,
            'name' => 'Paracetamol',
            'slug' => 'paracetamol-' . Str::random(6),
            'code' => 'PARA' . self::PRODUCT,
            'added_by' => $till === 'admin' ? 'admin' : 'seller',
            'user_id' => $till === 'admin' ? 0 : self::VENDOR,
            'seller_id' => $till === 'admin' ? 1 : 2,
            'seller_is' => $till === 'admin' ? 'admin' : 'seller',
            'product_type' => 'physical',
            'current_stock' => self::STOCK,
            'unit_price' => 100,
            StorefrontCatalog::COLUMN => $market,
            'variation' => json_encode([]),
            'choice_options' => json_encode([]),
            'colors' => json_encode([]),
            'images' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Markets on and this one configured. Whether it may SELL is the lifecycle's business: with no record a non-default market is a draft. */
    private function switchMarketsOn(bool $gateTheTill = true): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            PointOfSaleSaleRule::SETTING => $gateTheTill,
            'gcc.storefronts.countries.' . self::MARKET . '.active' => true,
            'gcc.storefronts.legal.grandfathered' => ['SA', self::MARKET],
        ]);

        DB::table('currencies')->insertOrIgnore(['id' => 3, 'name' => 'Kuwaiti Dinar', 'code' => 'KWD', 'symbol' => 'KWD', 'exchange_rate' => 1, 'status' => 1]);
        cache()->forget('active_currency_list');
        $this->approveNoTaxFor(self::MARKET);
        StorefrontCatalog::flush();
    }

    /** @return array{status: int, orders: int, stock: int, movements: int, body: string} */
    private function sellAtTheTill(string $till): array
    {
        return PosOperations::placeSale([
            'till' => $till,
            'product' => self::PRODUCT,
            'quantity' => 1,
            'amount' => 100.0,
            'seller' => self::VENDOR,
        ]);
    }

    /** @param array{orders: int, stock: int, movements: int} $sale */
    private function assertNothingWasWritten(array $sale): void
    {
        $this->assertSame(0, $sale['orders'], 'the refused sale wrote an order');
        $this->assertSame(0, DB::table('order_details')->count(), 'the refused sale wrote an order line');
        $this->assertSame(self::STOCK, $sale['stock'], 'the refused sale took the stock');
        $this->assertSame(0, $sale['movements'], 'the refused sale recorded a stock movement');
    }

    /** @param array{orders: int, stock: int} $sale */
    private function assertTheSaleWentThrough(array $sale): void
    {
        $this->assertSame(1, $sale['orders'], 'the sale should have become an order: ' . $sale['body']);
        $this->assertSame(self::STOCK - 1, $sale['stock'], 'the sale did not take its unit off the shelf');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tills')]
    public function test_a_panel_till_of_a_market_nobody_has_made_active_writes_nothing(string $till): void
    {
        $this->stockTheCounter(market: self::MARKET, till: $till);
        $this->switchMarketsOn();

        $this->assertNothingWasWritten($this->sellAtTheTill($till));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tills')]
    public function test_a_panel_till_of_a_market_a_person_has_paused_writes_nothing(string $till): void
    {
        $this->stockTheCounter(market: self::MARKET, till: $till);
        $this->switchMarketsOn();
        $this->pauseTheMarket(self::MARKET);

        $this->assertNothingWasWritten($this->sellAtTheTill($till));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tills')]
    public function test_a_panel_till_sells_the_default_market_over_the_counter(string $till): void
    {
        $this->stockTheCounter(market: 'SA', till: $till);
        $this->switchMarketsOn();

        $this->assertTheSaleWentThrough($this->sellAtTheTill($till));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tills')]
    public function test_a_panel_till_sells_goods_that_name_no_market(string $till): void
    {
        $this->stockTheCounter(market: '', till: $till);
        $this->switchMarketsOn();

        $this->assertTheSaleWentThrough($this->sellAtTheTill($till));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tills')]
    public function test_with_the_rule_switched_off_a_panel_till_sells_a_market_that_may_not_sell(string $till): void
    {
        $this->stockTheCounter(market: self::MARKET, till: $till);
        $this->switchMarketsOn(gateTheTill: false);

        $this->assertTheSaleWentThrough($this->sellAtTheTill($till));
    }

    /** A person pauses the market: the lifecycle record says paused, which is what the gate reads. */
    private function pauseTheMarket(string $market): void
    {
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: StorefrontLifecycle::settingName(country: ''));

        DB::table('business_settings')->updateOrInsert(
            ['type' => StorefrontLifecycle::settingName($market)],
            ['value' => json_encode([
                'state' => StorefrontLifecycle::PAUSED,
                'mode' => 'maintenance',
                'reason' => 'The test world',
                'message' => null,
                'until' => null,
                'changed_by' => 'The owner of the test world',
                'reference' => 'The test world',
                'changed_at' => now()->toIso8601String(),
            ]), 'created_at' => now(), 'updated_at' => now()],
        );

        clearWebConfigCacheKeys();
    }
}
