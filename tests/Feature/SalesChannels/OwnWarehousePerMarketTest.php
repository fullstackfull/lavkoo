<?php

namespace Tests\Feature\SalesChannels;

use App\Models\InventoryLocation;
use App\Services\SalesChannels\Inventory\InventoryLocationMarket;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use App\Services\SalesChannels\Inventory\LocationStockPage;
use App\Services\SalesChannels\Inventory\LocationStockReader;
use App\Services\SalesChannels\Inventory\PoolFigures;
use App\Services\SalesChannels\Inventory\PoolNet;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\BuildsStockPools;
use Tests\TestCase;

/**
 * A market may have an own warehouse of its own, and read it the way that market reads its stock (M2-07).
 *
 * `ensureDefaults()` makes exactly ONE own warehouse: it carries no market, so it belongs to the default storefront, and a second market
 * had no shelf at all. And `own_warehouse_source` is one platform-wide string, so a second market could not read its shelf through from its
 * own stock while Saudi Arabia kept typed balances, or the other way round.
 *
 * Both are now per market, and both are off as they ship:
 *
 *  1. with the per-market switch off the installation keeps the one own warehouse it has, and asking for another market's returns null;
 *  2. with it on, `own-warehouse-<market>` is made BESIDE it, stamped with that market, and the default storefront's row is never touched;
 *  3. the default storefront is refused a second row of its own, because it already has the one that exists;
 *  4. a market with no entry in `own_warehouse_source_by_market` -- which is every market as this ships -- reads the platform-wide value;
 *  5. a market with an entry reads its own, and the platform-wide value still answers for the unmarked row;
 *  6. a market's shelf is made and switched by the two commands, one market at a time, and lists, reads and counts that market's products only;
 *  7. with storefronts off the one own warehouse lists every product of the store, as it always has.
 */
class OwnWarehousePerMarketTest extends TestCase
{
    use BuildsSalesChannelSchema;
    use BuildsStockPools;

    private const SAUDI_PRODUCT = 81;

    private const KUWAITI_PRODUCT = 82;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSalesChannelSchema();
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        app(InventoryLocationMarket::class)->forget();
        config(['gcc.storefronts.default_country' => 'SA']);
    }

    private function locations(): InventoryLocationService
    {
        return app(InventoryLocationService::class);
    }

    /** The own warehouse reads through from the storefront's stock only once its row says so, which the audited command does. */
    private function theShelfIsSwitchedToPlatform(?string $market = null): void
    {
        $this->artisan('channels:stock-use-platform-for-own-warehouse', ['--apply' => true] + ($market === null ? [] : ['--market' => $market]))->assertSuccessful();
    }

    /** One product of each market, and the shelves of both made by the command an operator runs. */
    private function twoMarketsWithAShelfEach(): void
    {
        $this->buildAuditLog();
        $this->locations()->ensureDefaults();
        $this->storeProduct(self::SAUDI_PRODUCT, provider: null, stock: 5);
        $this->storeProduct(self::KUWAITI_PRODUCT, provider: null, stock: 9);
        DB::table('products')->where('id', self::KUWAITI_PRODUCT)->update([InventoryLocationMarket::COLUMN => 'KW']);
        $this->perMarketLocationsOn();
        $this->artisan('channels:inventory:ensure-market-locations', ['--market' => ['KW'], '--apply' => true])->assertSuccessful();
    }

    private function shelf(string $code): InventoryLocation
    {
        return InventoryLocation::query()->where('code', $code)->firstOrFail();
    }

    /** @return list<int> the products the stock screen lists for a shelf, which are the ones a snapshot of it names */
    private function listed(InventoryLocation $shelf): array
    {
        $onTheScreen = app(LocationStockPage::class)->for($shelf, null, 25)['rows']->getCollection()->pluck('product_id')->all();
        $this->assertSame($onTheScreen, array_column(app(LocationStockReader::class)->snapshot($shelf), 'product_id'), 'the screen and the snapshot of one shelf disagree');

        return $onTheScreen;
    }

    private function perMarketLocationsOn(): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'sales_channels.inventory.own_warehouse_per_market' => true,
        ]);
        app(InventoryLocationMarket::class)->forget();
    }

    public function test_with_the_switch_off_the_installation_keeps_the_one_own_warehouse_it_has(): void
    {
        $this->locations()->ensureDefaults();

        $this->assertNull($this->locations()->ensureOwnWarehouseFor('KW'), 'a market got a shelf of its own although the switch is off');
        $this->assertSame(
            1,
            InventoryLocation::query()->where('type', InventoryLocation::TYPE_OWN)->count(),
            'a second own warehouse exists although the switch is off',
        );
    }

    public function test_with_it_on_a_market_gets_its_own_shelf_beside_the_default_storefronts(): void
    {
        $this->locations()->ensureDefaults();
        $this->perMarketLocationsOn();

        $kuwait = $this->locations()->ensureOwnWarehouseFor('kw');

        $this->assertNotNull($kuwait, 'the market got no shelf of its own');
        $this->assertSame('own-warehouse-kw', $kuwait->code);
        $this->assertSame('KW', $kuwait->getAttribute(InventoryLocationMarket::COLUMN), 'the shelf does not say which market it is');
        $this->assertSame(InventoryLocation::TYPE_OWN, $kuwait->type);

        $this->assertNull(
            DB::table('inventory_locations')->where('code', InventoryLocationService::OWN_CODE)->value(InventoryLocationMarket::COLUMN),
            "the default storefront's own warehouse was stamped, so the row Saudi Arabia has is not the row it had",
        );
        $this->assertSame($kuwait->id, $this->locations()->ensureOwnWarehouseFor('KW')->id, 'asking twice made a second row');
    }

    public function test_the_default_storefront_is_refused_a_second_shelf_of_its_own(): void
    {
        $this->locations()->ensureDefaults();
        $this->perMarketLocationsOn();

        $this->assertNull(
            $this->locations()->ensureOwnWarehouseFor('SA'),
            'the default storefront was given a second own warehouse, so its stock would be in two places',
        );
    }

    public function test_a_market_with_no_source_of_its_own_reads_the_platform_wide_value(): void
    {
        $this->twoMarketsWithAShelfEach();
        $kuwait = $this->shelf('own-warehouse-kw');
        config([
            'sales_channels.inventory.own_warehouse_source' => 'platform',
            'sales_channels.inventory.own_warehouse_source_by_market' => [],
        ]);
        $this->theShelfIsSwitchedToPlatform('KW');

        $this->assertTrue(app(LocationStockReader::class)->readsPlatform($kuwait->refresh()), 'a market with no entry of its own did not read the platform-wide value');

        config(['sales_channels.inventory.own_warehouse_source' => 'manual']);

        $this->assertFalse(app(LocationStockReader::class)->readsPlatform($kuwait->refresh()));
    }

    public function test_a_market_with_a_source_of_its_own_reads_that_one_and_the_unmarked_row_keeps_the_platform_wide_one(): void
    {
        $this->twoMarketsWithAShelfEach();
        [$kuwait, $saudi] = [$this->shelf('own-warehouse-kw'), $this->shelf(InventoryLocationService::OWN_CODE)];
        config(['sales_channels.inventory.own_warehouse_source' => 'platform']);
        $this->theShelfIsSwitchedToPlatform();
        $this->theShelfIsSwitchedToPlatform('KW');
        config([
            'sales_channels.inventory.own_warehouse_source' => 'manual',
            'sales_channels.inventory.own_warehouse_source_by_market' => ['KW' => 'platform'],
        ]);

        $reader = app(LocationStockReader::class);

        $this->assertTrue($reader->readsPlatform($kuwait->refresh()), "Kuwait's shelf did not read what Kuwait says it reads");
        $this->assertFalse($reader->readsPlatform($saudi->refresh()), 'the default storefront followed another market\'s setting');

        config(['sales_channels.inventory.own_warehouse_source_by_market' => ['KW' => 'nonsense']]);

        $this->assertFalse($reader->readsPlatform($kuwait->refresh()), 'a value that is neither word was taken as "platform" rather than ignored');
    }

    public function test_one_markets_shelf_is_switched_and_another_markets_is_not_touched(): void
    {
        $this->twoMarketsWithAShelfEach();
        config([
            'sales_channels.inventory.own_warehouse_source' => 'manual',
            'sales_channels.inventory.own_warehouse_source_by_market' => ['KW' => 'platform'],
        ]);

        $this->artisan('channels:stock-use-platform-for-own-warehouse', ['--market' => 'kw'])->expectsOutputToContain('1 product(s) of the store would be read')->assertSuccessful();
        $this->assertSame('manual', $this->shelf('own-warehouse-kw')->source_of_truth, 'a dry run switched the shelf');
        $this->theShelfIsSwitchedToPlatform('kw');

        $this->assertSame(['platform', 'manual'], [$this->shelf('own-warehouse-kw')->source_of_truth, $this->shelf(InventoryLocationService::OWN_CODE)->source_of_truth]);
        $this->assertSame([(string) $this->shelf('own-warehouse-kw')->id], DB::table('audit_logs')->where('action', 'sales_channel.own_warehouse_source_changed')->pluck('subject_id')->map(static fn ($id): string => (string) $id)->all());
        $this->artisan('channels:stock-use-platform-for-own-warehouse', ['--apply' => true])->expectsOutputToContain('SALES_CHANNELS_OWN_WAREHOUSE_SOURCE is not "platform"')->assertFailed();
        $this->artisan('channels:stock-use-platform-for-own-warehouse', ['--market' => 'QA', '--apply' => true])->expectsOutputToContain('QA has no own warehouse of its own')->assertFailed();
    }

    public function test_a_shelf_lists_reads_and_counts_the_products_of_its_own_market_only(): void
    {
        $this->twoMarketsWithAShelfEach();
        config(['sales_channels.inventory.own_warehouse_source' => 'platform']);
        $this->theShelfIsSwitchedToPlatform();
        $this->theShelfIsSwitchedToPlatform('KW');
        [$saudi, $kuwait] = [$this->shelf(InventoryLocationService::OWN_CODE), $this->shelf('own-warehouse-kw')];

        $this->assertSame([[self::SAUDI_PRODUCT], [self::KUWAITI_PRODUCT]], [$this->listed($saudi), $this->listed($kuwait)]);

        $net = app(PoolNet::class);
        $this->assertSame([5, null], [$net->for($saudi, self::SAUDI_PRODUCT)->available, $net->for($saudi, self::KUWAITI_PRODUCT)->available], 'the Saudi shelf answered for a Kuwaiti product');
        $this->assertSame([null, 9], [$net->for($kuwait, self::SAUDI_PRODUCT)->available, $net->for($kuwait, self::KUWAITI_PRODUCT)->available], 'the Kuwaiti shelf answered for a Saudi product');
        $this->assertSame(PoolFigures::STOREFRONT_OWNED, $net->for($kuwait, self::KUWAITI_PRODUCT)->refusal, 'the units of the store were offered to a channel, which waits for the owner\'s decision');
    }

    public function test_with_storefronts_off_the_one_own_warehouse_lists_every_product_of_the_store(): void
    {
        $this->twoMarketsWithAShelfEach();
        config(['gcc.storefronts.enabled' => false, 'sales_channels.inventory.own_warehouse_source' => 'platform']);
        $this->theShelfIsSwitchedToPlatform();
        $own = $this->shelf(InventoryLocationService::OWN_CODE);

        $this->assertSame([self::SAUDI_PRODUCT, self::KUWAITI_PRODUCT], $this->listed($own));
        $this->assertSame(9, app(LocationStockReader::class)->availability($own, self::KUWAITI_PRODUCT)->available);
    }
}
