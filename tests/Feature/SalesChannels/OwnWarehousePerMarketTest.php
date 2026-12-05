<?php

namespace Tests\Feature\SalesChannels;

use App\Models\InventoryLocation;
use App\Services\SalesChannels\Inventory\InventoryLocationMarket;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use App\Services\SalesChannels\Inventory\LocationStockReader;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsSalesChannelSchema;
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
 *  5. a market with an entry reads its own, and the platform-wide value still answers for the unmarked row.
 */
class OwnWarehousePerMarketTest extends TestCase
{
    use BuildsSalesChannelSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSalesChannelSchema();
        app(InventoryLocationMarket::class)->forget();
        config(['gcc.storefronts.default_country' => 'SA']);
    }

    private function locations(): InventoryLocationService
    {
        return app(InventoryLocationService::class);
    }

    /** The own warehouse reads through from the storefront's stock only once its row says so, which the audited command does. */
    private function theShelfIsSwitchedToPlatform(InventoryLocation ...$locations): void
    {
        foreach ($locations as $location) {
            $location->forceFill(['source_of_truth' => InventoryLocation::TRUTH_PLATFORM])->save();
        }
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
        $this->locations()->ensureDefaults();
        $this->perMarketLocationsOn();
        $kuwait = $this->locations()->ensureOwnWarehouseFor('KW');

        $this->theShelfIsSwitchedToPlatform($kuwait);
        config([
            'sales_channels.inventory.own_warehouse_source' => 'platform',
            'sales_channels.inventory.own_warehouse_source_by_market' => [],
        ]);

        $this->assertTrue(app(LocationStockReader::class)->readsPlatform($kuwait->refresh()), 'a market with no entry of its own did not read the platform-wide value');

        config(['sales_channels.inventory.own_warehouse_source' => 'manual']);

        $this->assertFalse(app(LocationStockReader::class)->readsPlatform($kuwait->refresh()));
    }

    public function test_a_market_with_a_source_of_its_own_reads_that_one_and_the_unmarked_row_keeps_the_platform_wide_one(): void
    {
        $this->locations()->ensureDefaults();
        $this->perMarketLocationsOn();
        $kuwait = $this->locations()->ensureOwnWarehouseFor('KW');
        $saudi = InventoryLocation::query()->where('code', InventoryLocationService::OWN_CODE)->firstOrFail();

        $this->theShelfIsSwitchedToPlatform($kuwait, $saudi);
        config([
            'sales_channels.inventory.own_warehouse_source' => 'manual',
            'sales_channels.inventory.own_warehouse_source_by_market' => ['KW' => 'platform'],
        ]);

        $reader = app(LocationStockReader::class);

        $this->assertTrue($reader->readsPlatform($kuwait->refresh()), "Kuwait's shelf did not read what Kuwait says it reads");
        $this->assertFalse($reader->readsPlatform($saudi), 'the default storefront followed another market\'s setting');

        config(['sales_channels.inventory.own_warehouse_source_by_market' => ['KW' => 'nonsense']]);

        $this->assertFalse($reader->readsPlatform($kuwait->refresh()), 'a value that is neither word was taken as "platform" rather than ignored');
    }
}
