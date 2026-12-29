<?php

namespace Tests\Feature\SalesChannels;

use App\Http\Controllers\Admin\SalesChannels\ChannelLabels;
use App\Models\InventoryLocation;
use App\Models\InventoryPool;
use App\Models\InventoryReservation;
use App\Models\SalesChannelAccount;
use App\Models\SalesChannelProductMapping;
use App\Models\SalesChannelSyncState;
use App\Services\SalesChannels\Inventory\Allocation\PoolAllocationService;
use App\Services\SalesChannels\Inventory\InventoryLocationMarket;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use App\Services\SalesChannels\Inventory\PoolKey;
use App\Services\Storefront\StorefrontMarketRows;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsRemoteOrders;
use Tests\Support\BuildsStockPools;

/**
 * The hub says which shared stock needs a person (promised beyond what is held, shown beyond what is left, shown though its source is not confirmed, quantities frozen by a late
 * order import, order units no stock is told about, reservations held for days) and the stock screen says how each pool is shared. Both only read.
 */
class AdminSalesChannelsStockAttentionTest extends AdminSalesChannelsTestCase
{
    use BuildsRemoteOrders;
    use BuildsStockPools;

    private const PRODUCT = 50;

    private const KUWAITI_PRODUCT = 51;

    private const KUWAITI_SELLER = '7654320';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00 UTC'));
        app(InventoryLocationService::class)->ensureDefaults();
        $this->storeProduct(self::PRODUCT);
    }

    private function hub(): string
    {
        return $this->get(route('admin.sales-channels.index'))->assertOk()->getContent();
    }

    private function divide(): void
    {
        app(PoolAllocationService::class)->allocate(new PoolKey($this->torodLocation()->id, self::PRODUCT));
    }

    public function test_the_hub_lists_a_pool_promised_beyond_what_it_holds_with_the_orders_holding_it_newest_first(): void
    {
        $this->providerFigure(self::PRODUCT, 3, now()->subMinutes(30));
        $this->storeOrder(1, self::PRODUCT, 2);
        $account = $this->trendyolAccount();
        $this->stockListing($account, self::PRODUCT, $this->torodLocation(), 'BAR-1');
        $this->ingestOrder($account, 'ORD-A', 'BAR-1', 1);
        $this->ingestOrder($account, 'ORD-B', 'BAR-1', 1);
        $this->divide();

        $html = $this->hub();

        $this->assertStringContainsString(e(translate('attention_stock_deficit')), $html);
        $this->assertStringContainsString('Product 50', $html);
        $this->assertStringContainsString(e(strtr(translate(':pieces_promised_beyond_the_stock'), [':pieces' => countOf(of: 'piece', count: 1)])), $html);
        $this->assertStringContainsString(e(translate('held_by_orders')) . ': ORD-B, ORD-A', $html, 'the order that arrived last is first');
        $this->assertSame(0, InventoryReservation::where('state', 'released')->count(), 'the hub only reads');
        Http::assertNothingSent();
    }

    public function test_the_hub_lists_a_pool_whose_channels_are_shown_more_than_is_left(): void
    {
        $this->providerFigure(self::PRODUCT, 20, now()->subMinutes(30));
        $first = $this->stockListing($this->trendyolAccount(), self::PRODUCT, $this->torodLocation(), 'BAR-A');
        $second = $this->stockListing($this->trendyolAccount(sellerId: '7654321'), self::PRODUCT, $this->torodLocation(), 'BAR-B');
        $this->divide();
        SalesChannelProductMapping::query()->update(['last_published_quantity' => 10]);
        $this->storeOrder(1, self::PRODUCT, 10);
        $this->divide();

        $html = $this->hub();

        $this->assertStringContainsString(e(translate('attention_stock_over_offered')), $html);
        $this->assertStringContainsString(e(translate('shown_on_channels')) . ': 20. ' . e(translate('net_to_offer')) . ': 10', $html);
        $this->assertNotNull($first->id + $second->id);
    }

    public function test_the_hub_lists_a_listing_that_still_shows_stock_its_source_no_longer_confirms(): void
    {
        $this->providerFigure(self::PRODUCT, 10, now()->subHours(5));
        $listing = $this->stockListing($this->trendyolAccount(), self::PRODUCT, $this->torodLocation(), 'BAR-STALE');
        $listing->forceFill(['last_published_quantity' => 6])->save();
        $this->divide();

        $html = $this->hub();

        $this->assertStringContainsString(e(translate('attention_stock_source_not_confirmed')), $html);
        $this->assertStringContainsString('BAR-STALE', $html);
        $this->assertStringContainsString(e(translate('publish_skip_stock_not_confirmed')) . ' (' . e(translate('stock_quality_stale')) . ')', $html);
    }

    public function test_the_hub_lists_the_pool_whose_channels_show_more_than_is_left_when_a_listing_that_was_switched_off_still_shows_its_units(): void
    {
        $this->providerFigure(self::PRODUCT, 10, now()->subMinutes(30));
        $first = $this->trendyolAccount();
        $second = $this->trendyolAccount(sellerId: '7654321');
        $off = $this->stockListing($first, self::PRODUCT, $this->torodLocation(), 'BAR-A', ['last_published_quantity' => 5, 'last_published_at' => now()->subHour()]);
        $this->stockListing($second, self::PRODUCT, $this->torodLocation(), 'BAR-B', ['last_published_quantity' => 5, 'last_published_at' => now()->subHour()]);
        $this->divide();
        $off->forceFill(['inventory_publish' => false, 'allocation' => null])->save();
        $this->storeOrder(1, self::PRODUCT, 8);
        $this->divide();

        $html = $this->hub();

        $this->assertStringContainsString(e(translate('attention_stock_over_offered')), $html);
        $this->assertStringContainsString(e(translate('shown_on_channels')) . ': 10. ' . e(translate('net_to_offer')) . ': 2', $html, 'A still shows 5 and cannot be lowered from here, B shows 5 until it is lowered: more than the 2 left');
        $this->assertStringContainsString(e(translate('attention_stock_not_updated')), $html);
        $this->assertStringContainsString(e(translate('publish_skip_outside_the_pool')) . '. ' . e(translate('the_channel_shows')) . ': 5', $html);
    }

    public function test_the_hub_lists_a_listing_a_rule_now_refuses_while_its_channel_still_shows_the_quantity_it_was_given(): void
    {
        $this->storeProduct(60, 'torod_point', 10, json_encode([['type' => 'Red', 'price' => 10, 'qty' => 5], ['type' => 'Blue', 'price' => 10, 'qty' => 5]]));
        $this->providerFigure(60, 8, now()->subHour());
        $listing = $this->stockListing($this->trendyolAccount(), 60, $this->torodLocation(), 'WHOLE', ['last_published_quantity' => 8, 'last_published_at' => now()->subHour()]);
        app(PoolAllocationService::class)->allocate(new PoolKey($this->torodLocation()->id, 60));

        $html = $this->hub();

        $this->assertStringContainsString(e(translate('attention_stock_not_updated')), $html);
        $this->assertStringContainsString('WHOLE', $html);
        $this->assertStringContainsString(e(translate('publish_skip_variant_key_required')) . '. ' . e(translate('the_channel_shows')) . ': 8', $html, 'it shows 8 and will not be updated again');
        $this->assertNotNull($listing->refresh()->allocation);
    }

    public function test_the_hub_says_which_accounts_have_their_quantities_frozen_by_a_late_order_import(): void
    {
        $this->providerFigure(self::PRODUCT, 10, now()->subMinutes(30));
        $late = $this->trendyolAccount();
        $never = $this->trendyolAccount(sellerId: '7654321');
        $backlog = $this->trendyolAccount(sellerId: '7654322');
        $withoutImport = $this->trendyolAccount(capabilities: ['connection_test', 'read_only_sync', 'product_sync', 'inventory_publishing'], sellerId: '7654323');
        foreach ([$late, $never, $backlog, $withoutImport] as $number => $account) {
            $this->stockListing($account, self::PRODUCT, $this->torodLocation(), 'BAR-' . $number);
        }
        SalesChannelSyncState::create(['account_id' => $late->id, 'resource' => 'orders', 'last_success_at' => now()->subHour()]);
        SalesChannelSyncState::create(['account_id' => $never->id, 'resource' => 'orders']);
        SalesChannelSyncState::create(['account_id' => $backlog->id, 'resource' => 'orders', 'last_success_at' => now()->subMinute(), 'cursor' => json_encode(['page' => 26])]);
        $this->divide();

        $html = $this->hub();

        $this->assertStringContainsString(e(translate('attention_stock_raises_frozen')), $html);
        $this->assertStringContainsString(e(translate('last_successful_order_import')) . ': ' . now()->subHour()->format('Y-m-d H:i'), $html);
        $this->assertStringContainsString(e(translate('no_successful_order_import_yet')), $html);
        $this->assertStringContainsString(e(translate('order_import_is_part_way_through_a_backlog')), $html, 'a sweep that stopped part of the way stamped its time: the hub does not call that a recent import');
        $this->assertStringContainsString(e(translate('order_import_is_off_so_a_quantity_here_is_never_raised')), $html);
    }

    public function test_the_hub_counts_order_units_no_stock_is_told_about(): void
    {
        $account = $this->trendyolAccount();
        $this->ingestOrder($account, 'ORD-X', 'NOT-A-LISTING', 4);

        $html = $this->hub();

        $this->assertStringContainsString(e(translate('attention_stock_unattributed')), $html);
        $this->assertStringContainsString(e(strtr(translate(':pieces_on_orders_tied_to_no_product_or_place'), [':pieces' => countOf(of: 'piece', count: 4)])), $html);
    }

    public function test_the_hub_lists_reservations_held_for_days(): void
    {
        $this->providerFigure(self::PRODUCT, 20, now()->subMinutes(30));
        $account = $this->trendyolAccount();
        $this->stockListing($account, self::PRODUCT, $this->torodLocation(), 'BAR-1');
        $mapping = $this->ingestOrder($account, 'ORD-OLD', 'BAR-1', 2);
        InventoryReservation::query()->update(['reserved_at' => now()->subDays(10)]);

        $html = $this->hub();

        $this->assertStringContainsString(e(translate('attention_stock_aged_holds')), $html);
        $this->assertStringContainsString('ORD-OLD', $html);
        $this->assertStringContainsString(e(strtr(translate(':pieces_held_since_:date'), [':pieces' => countOf(of: 'piece', count: 2), ':date' => dateForItsReaders(now()->subDays(10), 'j F Y')])), $html);
        $this->assertNotNull($mapping);
    }

    public function test_a_healthy_pool_raises_none_of_them(): void
    {
        $this->providerFigure(self::PRODUCT, 20, now()->subMinutes(30));
        $account = $this->trendyolAccount();
        $this->stockListing($account, self::PRODUCT, $this->torodLocation(), 'BAR-1');
        $this->ingestOrder($account, 'ORD-1', 'BAR-1', 2);
        $this->completeOrderSweep($account);
        $this->divide();

        $html = $this->hub();

        foreach (['attention_stock_deficit', 'attention_stock_over_offered', 'attention_stock_source_not_confirmed', 'attention_stock_raises_frozen', 'attention_stock_unattributed', 'attention_stock_aged_holds'] as $key) {
            $this->assertStringNotContainsString(e(translate($key)), $html, $key);
        }
    }

    /**
     * THE DEFECT: the over-offered section was BLIND to a pool of any market but the default one.
     *
     * That section groups the listings by the `allocation.pool` string the division wrote on each of them, and looks each pool up by the
     * key it builds from the pool row. A pool's market is part of its identity (M-656, M-745), so the written string ends `@KW` -- and the
     * key this screen built named no market, so the lookup missed, `?? 0` answered, and the one section of this screen that exists to catch
     * units being sold twice reported nothing at all for every market but Saudi Arabia.
     *
     * The same world as the Saudi case above, one market along: 20 units of a Kuwaiti product on the Kuwaiti shelf, divided between two
     * Kuwaiti accounts, and both channels still showing 11 each -- two more than the pool holds. (The Saudi case takes its units away with
     * a store order instead; `BuildsStockPools::storeOrder` records every fulfilment line under `torod_point`, so a store order against an
     * M5AZN product takes nothing from this shelf. Noted in the handoff; this test does not need it.)
     */
    public function test_the_hub_lists_a_pool_of_another_market_whose_channels_are_shown_more_than_is_left(): void
    {
        $this->theMarketsExist();
        $this->kuwaitiProduct();
        $first = $this->kuwaitiAccount(self::KUWAITI_SELLER);
        $second = $this->kuwaitiAccount('7654321');
        $this->stockListing($first, self::KUWAITI_PRODUCT, $this->kuwaitiShelf(), 'BAR-KW-A');
        $this->stockListing($second, self::KUWAITI_PRODUCT, $this->kuwaitiShelf(), 'BAR-KW-B');
        $this->divideKuwait();
        SalesChannelProductMapping::query()->update(['last_published_quantity' => 11]);

        // The pool the division wrote really is Kuwait's, or this test would be measuring the Saudi case twice.
        $this->assertSame('KW', (string) InventoryPool::where('product_id', self::KUWAITI_PRODUCT)->sole()->storefront_country);
        $this->assertSame(
            $this->kuwaitiShelf()->id . ':' . self::KUWAITI_PRODUCT . ':@KW',
            (string) SalesChannelProductMapping::where('listing_key', 'BAR-KW-A')->sole()->allocation['pool'],
            'the string the screen has to look the pool up by',
        );

        $html = $this->hub();

        $this->assertStringContainsString(e(translate('attention_stock_over_offered')), $html);
        $this->assertStringContainsString(e(translate('shown_on_channels')) . ': 22. ' . e(translate('net_to_offer')) . ': 20', $html);
        $this->assertStringContainsString('Product ' . self::KUWAITI_PRODUCT, $html);
    }

    /**
     * And the market that was always right stays right once the pool table keys by a market.
     *
     * Kept beside the test above because the cheapest wrong fix is to append the market unconditionally: every pool that exists today holds
     * `''` in that column, and a key that spelled it `@SA`, or `@`, would stop matching its own stored string and silence the Saudi
     * section instead of the Kuwaiti one.
     */
    public function test_the_default_markets_pool_is_still_read_once_the_pool_table_keys_by_a_market(): void
    {
        $this->theMarketsExist();
        $this->providerFigure(self::PRODUCT, 20, now()->subMinutes(30));
        $first = $this->trendyolAccount();
        $second = $this->trendyolAccount(sellerId: '7654321');
        $this->stockListing($first, self::PRODUCT, $this->torodLocation(), 'BAR-A');
        $this->stockListing($second, self::PRODUCT, $this->torodLocation(), 'BAR-B');
        $this->divide();
        SalesChannelProductMapping::query()->update(['last_published_quantity' => 10]);
        $this->storeOrder(1, self::PRODUCT, 10);
        $this->divide();

        $this->assertSame('', (string) InventoryPool::where('product_id', self::PRODUCT)->sole()->storefront_country, 'a Saudi pool names no market, as every pool of this platform does');

        $html = $this->hub();

        $this->assertStringContainsString(e(translate('attention_stock_over_offered')), $html);
        $this->assertStringContainsString(e(translate('shown_on_channels')) . ': 20. ' . e(translate('net_to_offer')) . ': 10', $html);
    }

    /** The markets the products, the shelves and the pools carry, and the switch that makes anything read them. */
    private function theMarketsExist(): void
    {
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        (require database_path('migrations/2027_01_07_100000_add_market_to_inventory_pools.php'))->up();
        config(['gcc.storefronts.enabled' => true]);
        app(StorefrontMarketRows::class)->forget();
        app(InventoryLocationMarket::class)->forget();
    }

    /** A Kuwaiti product on the Kuwaiti shelf, with 20 units the supplier confirms. */
    private function kuwaitiProduct(): void
    {
        $this->storeProduct(self::KUWAITI_PRODUCT, provider: 'm5azn');
        DB::table('products')->where('id', self::KUWAITI_PRODUCT)->update([StorefrontMarketRows::COLUMN => 'KW']);
        $this->kuwaitiShelf()->forceFill([StorefrontMarketRows::COLUMN => 'KW'])->save();
        $this->providerFigure(self::KUWAITI_PRODUCT, 20, now()->subMinutes(30), provider: 'm5azn');
        app(InventoryLocationMarket::class)->forget();
    }

    /** The M5AZN supplier stock, which this world uses as the Kuwaiti shelf: a shelf belongs to a market of its own (E11-F19). */
    private function kuwaitiShelf(): InventoryLocation
    {
        return app(InventoryLocationService::class)->ensureDefaults()[1];
    }

    /** A Trendyol account that sells in Kuwait: `storefront_code` is the setting Trendyol keeps its own storefront under. */
    private function kuwaitiAccount(string $sellerId): SalesChannelAccount
    {
        $account = $this->trendyolAccount(sellerId: $sellerId);
        $account->forceFill(['settings' => ['storefront_code' => 'KW', 'integration_name' => 'PharmacyHub']])->save();

        return $account->fresh();
    }

    private function divideKuwait(): void
    {
        app(PoolAllocationService::class)->allocate(PoolKey::ofListing(
            (new SalesChannelProductMapping())->forceFill(['product_id' => self::KUWAITI_PRODUCT, 'variant_key' => '']),
            (int) $this->kuwaitiShelf()->id,
        ));
    }

    public function test_the_stock_screen_shows_how_a_pool_is_shared_and_what_each_channel_promised(): void
    {
        $this->providerFigure(self::PRODUCT, 20, now()->subMinutes(30));
        InventoryPool::create((new PoolKey($this->torodLocation()->id, self::PRODUCT))->columns() + ['safety_buffer' => 2]);
        $first = $this->trendyolAccount();
        $second = $this->trendyolAccount(sellerId: '7654321');
        $this->stockListing($first, self::PRODUCT, $this->torodLocation(), 'BAR-A');
        $this->stockListing($second, self::PRODUCT, $this->torodLocation(), 'BAR-B', ['stock_share_mode' => 'fixed', 'stock_share_value' => 5]);
        $this->ingestOrder($first, 'ORD-1', 'BAR-A', 2);
        $this->divide();

        $html = $this->get(route('admin.sales-channels.inventory.index', ['location' => $this->torodLocation()->id]))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<div class="is-first"><dt>[^<]*<\/dt><dd class="k-num">20<\/dd><\/div>\s*<div class="is-orders"><dt>[^<]*<\/dt><dd class="k-num">2<\/dd>(?:<small>[^<]*<\/small>)*<\/div>\s*<div class="is-store"><dt>[^<]*<\/dt><dd class="k-num">0<\/dd><\/div>\s*<div class="is-net"><dt>[^<]*<\/dt><dd class="k-num">16</s', $html, '20, less 2 held, less the pool\'s buffer of 2: 16');
        $this->assertStringContainsString(e(app(ChannelLabels::class)->outlet('trendyol')) . ': 2', $html, 'what each channel promised');
        $this->assertStringContainsString(e(translate('pool_buffer')) . ': 2', $html);
        $this->assertStringContainsString(e(translate('listings_sharing_this_stock')) . ' (2)', $html);
        foreach (['BAR-A', 'BAR-B', $first->name] as $shown) {
            $this->assertStringContainsString($shown, $html);
        }
        $this->assertStringContainsString(e(translate('stock_entitled')) . ': 5', $html, 'the fixed share of the second listing');
        $this->assertStringContainsString(e(translate('stock_entitled')) . ': 11', $html, 'and the first takes what is left: 16 - 5');
        Http::assertNothingSent();
    }
}
