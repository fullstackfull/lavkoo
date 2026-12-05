<?php

namespace Tests\Feature\Queue;

use App\Jobs\SalesChannels\DrainStockEvents;
use App\Models\ChannelStockEvent;
use App\Models\Product;
use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\Inventory\Allocation\PoolMarket;
use App\Services\SalesChannels\Inventory\Outbox\StockEventDrain;
use App\Services\SalesChannels\Inventory\Outbox\StockEventOutbox;
use App\Services\SalesChannels\Inventory\PoolKey;
use App\Services\SalesChannels\Publishing\DirtyPoolRun;
use App\Services\SalesChannels\Support\ChannelOperations;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Tests\Support\BuildsRemoteOrders;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\BuildsStockPools;
use Tests\Support\CreatesChannelAccounts;
use Tests\Support\RecordsThePoolsItWasGiven;
use Tests\TestCase;

/**
 * M-504's last clause, for the last of the four classes that declare `no market of its own`: `SalesChannels\DrainStockEvents`.
 *
 * Its declaration reads: "Drains the stock outbox for every marketplace channel, queued by the outbox itself when rows appear. The rows
 * are of every market, so narrowing it would leave another market's stock unsent." `EveryQueuedClassDeclaresItsMarketTest` proves the
 * WIRING -- that the job binds no market -- and nothing proved the sentence. This does, and it is the one of the four whose answer is
 * already in CODE rather than in prose: `StockEventDrain::poolsOf()` asks `PoolMarket::ofProduct()` for EACH event and builds one pool key
 * per market, so a pass over rows of two markets produces two pools rather than two rows of one market's pool.
 *
 * One market is put in force -- what `ServeInItsStorefront` does for the 22 classes that do carry a market -- and both markets' rows are
 * still claimed and both pools still handed over. The CONTROL is the same as the other three cases need: a query that consults
 * `StorefrontCatalog` in the same world answers ONE product, so the drain works both because it does not ask.
 *
 * Nothing reaches a channel: stray requests are refused, and what the publisher then does with each pool is its own business and the
 * subject of `StockOutboxTest`. What is claimed here is only that every market's row was ATTENDED in one pass.
 */
class TheStockDrainWorksEveryMarketsRowsInOnePassTest extends TestCase
{
    use BuildsRemoteOrders;
    use BuildsSalesChannelSchema;
    use BuildsStockPools;
    use CreatesChannelAccounts;

    private const SAUDI_PRODUCT = 60;

    private const KUWAITI_PRODUCT = 61;

    private SalesChannelAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSalesChannelSchema();
        config(['sales_channels.enabled' => true, 'sales_channels.external_writes_enabled' => true]);
        Http::preventStrayRequests();
        Sleep::fake();
        Cache::flush();
        ChannelOperations::flush();
        $this->travelTo(CarbonImmutable::parse('2026-11-13 12:00:00 UTC'));

        // The test queue would run the nudge inside the call that recorded the event, and these cases are about what ONE drain does.
        Queue::fake();
        StockEventOutbox::$runId = '';

        $this->theMarketColumnsThisFeatureReads();

        $this->account = $this->trendyolAccount();

        foreach ([self::SAUDI_PRODUCT => 'SA', self::KUWAITI_PRODUCT => 'KW'] as $productId => $market) {
            $this->storeProduct($productId);
            DB::table('products')->where('id', $productId)->update([StorefrontCatalog::COLUMN => $market]);
            $this->providerFigure($productId, 20, now()->subHour());
            $this->stockListing($this->account, $productId, $this->torodLocation(), 'LK-' . $productId);
            $this->ingestOrder($this->account, 'TY-' . $productId, 'LK-' . $productId, 3);
        }

        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        StorefrontCatalog::flush();

        RecordsThePoolsItWasGiven::forget();
        $this->app->bind(DirtyPoolRun::class, static fn ($app): DirtyPoolRun => new RecordsThePoolsItWasGiven(
            $app->make(\App\Services\SalesChannels\Inventory\Allocation\DirtyPools::class),
            $app->make(\App\Services\SalesChannels\Inventory\Allocation\PoolMembers::class),
            $app->make(\App\Services\SalesChannels\Inventory\Allocation\PoolAllocationService::class),
            $app->make(\App\Services\SalesChannels\Publishing\StockPricePublisher::class),
        ));
    }

    protected function tearDown(): void
    {
        app()->forgetInstance(StorefrontContext::class);

        parent::tearDown();
    }

    /**
     * `PoolMarket` works a pool's market out only when the products carry one AND the pool table keys its rows by one. Both come from
     * their own migrations on a real installation and the shared schema builder carries neither, so the products column is added as its
     * migration adds it and the pool table's migration is RUN -- it re-keys the unique index as well, and the upsert that marks a pool
     * dirty names that index as its conflict target.
     */
    private function theMarketColumnsThisFeatureReads(): void
    {
        if (!Schema::hasColumn('products', StorefrontCatalog::COLUMN)) {
            Schema::table('products', fn ($table) => $table->string(StorefrontCatalog::COLUMN, 2)->nullable());
        }

        // The pool table's own migration, run in full: it adds the column AND re-keys the unique index, and the upsert that marks a pool
        // dirty names that index as its conflict target. Adding only the column leaves the two disagreeing and every mark raises.
        if (!Schema::hasColumn('inventory_pools', StorefrontCatalog::COLUMN)) {
            (require database_path('migrations/2027_01_07_100000_add_market_to_inventory_pools.php'))->up();
        }
    }

    /** The market the queue middleware puts in force for a class that carries one, bound here by hand for a class that does not. */
    private function theKuwaitiMarketIsInForce(): void
    {
        app()->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->contextOfRecordedCountry(countryCode: 'KW'));
    }

    public function test_both_markets_rows_are_in_the_outbox_before_the_drain_runs(): void
    {
        $this->assertSame(2, ChannelStockEvent::query()->where('state', ChannelStockEvent::PENDING)->count());
    }

    /** The two products really do belong to different markets, so a pass that works both is working two markets and not one twice. */
    public function test_the_two_rows_belong_to_different_markets(): void
    {
        $market = app(PoolMarket::class);

        $this->assertTrue($market->applies(), 'the pool market is not worked out at all here, so this suite proves nothing about markets');
        $this->assertSame(PoolKey::DEFAULT_MARKET, $market->ofProduct(self::SAUDI_PRODUCT), 'Saudi Arabia is the default market, whose pools carry no code');
        $this->assertSame('KW', $market->ofProduct(self::KUWAITI_PRODUCT));
    }

    public function test_one_drain_claims_every_markets_rows_while_one_market_is_in_force(): void
    {
        $this->theKuwaitiMarketIsInForce();

        $worked = app(StockEventDrain::class)->drain();

        $this->assertSame(2, $worked['claimed'], 'the drain left another market\'s stock unsent: it claimed only the market in force');
        $this->assertSame(2, $worked['pools'], 'one of the two rows was not made into a pool of its own');
        $this->assertSame(0, ChannelStockEvent::query()->where('state', ChannelStockEvent::PENDING)->count(), 'a row was left pending');

        // The pool COUNT cannot see a wrong market -- two products make two keys whichever market is stamped on them, and that mutation
        // came back inert. So the markets the drain actually handed over are read, and they are each product's own: the Saudi product's
        // pool carries the default market's empty code and the Kuwaiti product's carries KW, while KW is the market in force for both.
        $markets = RecordsThePoolsItWasGiven::marketsHandedOver();
        sort($markets);

        $this->assertSame(
            [PoolKey::DEFAULT_MARKET, 'KW'],
            $markets,
            'the drain stamped the market in force on every pool, so one market\'s stock figure was computed as though it were another\'s',
        );
    }

    /** The job, not the service, because the job is what the queue runs and what the census classifies. */
    public function test_the_queued_job_itself_works_every_markets_rows(): void
    {
        $this->theKuwaitiMarketIsInForce();

        (new DrainStockEvents())->handle(app(StockEventDrain::class));

        $this->assertSame(0, ChannelStockEvent::query()->where('state', ChannelStockEvent::PENDING)->count(), 'the job left a market\'s row pending');
    }

    /**
     * The control, and without it the cases above prove nothing: the market bound there really IS in force, and a query that consults
     * `StorefrontCatalog` in the same world answers one product while the drain worked two markets' rows.
     */
    public function test_the_bound_market_would_have_narrowed_a_query_that_asked(): void
    {
        $this->theKuwaitiMarketIsInForce();

        $this->assertSame('KW', StorefrontCatalog::country(), 'nothing is bound, so the cases above bind nothing either');
        $this->assertSame(
            [self::KUWAITI_PRODUCT],
            StorefrontCatalog::restrict(Product::query())->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            'the bound market narrows nothing here, so a drain working both rows says nothing about whether it binds one',
        );
    }
}
