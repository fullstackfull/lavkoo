<?php

namespace Tests\Feature\Settings;

use App\Enums\SalesChannels\ChannelOrderStatus;
use App\Http\Controllers\Admin\SalesChannels\Support\StockAttention;
use App\Jobs\SalesChannels\DrainStockEvents;
use App\Models\ChannelStockEvent;
use App\Models\InventoryPool;
use App\Models\InventoryReservation;
use App\Models\SalesChannelAccount;
use App\Models\SalesChannelProductMapping;
use App\Models\SalesChannelSyncState;
use App\Services\SalesChannels\Inventory\Allocation\DirtyPools;
use App\Services\SalesChannels\Inventory\Allocation\LagEstimator;
use App\Services\SalesChannels\Inventory\Allocation\OrderFreshness;
use App\Services\SalesChannels\Inventory\LocationStockReader;
use App\Services\SalesChannels\Inventory\Outbox\StockEventOutbox;
use App\Services\SalesChannels\Inventory\PoolKey;
use App\Services\SalesChannels\Publishing\DirtyPoolRun;
use App\Services\SalesChannels\Publishing\StockPricePublisher;
use App\Services\SalesChannels\Support\ChannelOperations;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsRemoteOrders;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\BuildsStockPools;
use Tests\Support\CreatesChannelAccounts;
use Tests\TestCase;

/** Each figure that governs the stock shared between the shop and its channels, once at one value and once at another. A stand-in answers for the channel. */
class TheFiguresOfTheSharedStockAreTheOperatorsTest extends TestCase
{
    use BuildsRemoteOrders;
    use BuildsSalesChannelSchema;
    use BuildsStockPools;
    use CreatesChannelAccounts;

    private const PRODUCT = 50;

    private SalesChannelAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSalesChannelSchema();
        config(['sales_channels.enabled' => true, 'sales_channels.external_writes_enabled' => true]);
        Http::preventStrayRequests();
        Http::fake(['apigw.trendyol.com/*' => Http::response(['batchRequestId' => 'batch-1'])]);
        Sleep::fake();
        Queue::fake();
        Cache::flush();
        ChannelOperations::flush();
        $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00 UTC'));
        $this->account = $this->trendyolAccount();
        $this->storeProduct(self::PRODUCT);
    }

    #[DataProvider('whatTheShopKeeps')]
    public function test_the_shop_keeps_back_what_the_operator_says(string $mode, int $value, int $offered): void
    {
        config(['sales_channels.stock.allocation.storefront_reserve_mode' => $mode, 'sales_channels.stock.allocation.storefront_reserve_value' => $value]);
        $this->figure(40);
        $this->listing();

        $this->publish();

        $this->assertSame([$offered], $this->sent());
    }

    public static function whatTheShopKeeps(): array
    {
        return ['ten in a hundred' => ['percent', 10, 36], 'fifty in a hundred' => ['percent', 50, 20], 'ten pieces' => ['fixed', 10, 30]];
    }

    #[DataProvider('dropsWorthSendingAtOnce')]
    public function test_a_drop_is_sent_at_once_from_the_figure_of_the_operator_on(string $setting, int $value, array $sent): void
    {
        config(['sales_channels.stock.allocation.reduction_always_below_units' => 10, 'sales_channels.stock.allocation.reduction_dead_band_percent' => 10]);
        config(["sales_channels.stock.allocation.$setting" => $value]);
        $this->figure(200);
        $this->listing();
        $this->publish();
        $this->storeOrder(1, self::PRODUCT, 10);

        app(DirtyPools::class)->mark([$this->key()]);
        app(DirtyPoolRun::class)->run();

        $this->assertSame($sent, $this->sent());
    }

    public static function dropsWorthSendingAtOnce(): array
    {
        return [
            'five in a hundred against ten' => ['reduction_dead_band_percent', 10, [200]],
            'five in a hundred against five' => ['reduction_dead_band_percent', 5, [200, 190]],
            'a hundred and ninety left against a hundred' => ['reduction_always_below_units', 100, [200]],
            'a hundred and ninety left against a hundred and ninety' => ['reduction_always_below_units', 190, [200, 190]],
        ];
    }

    public function test_after_a_deficit_a_quantity_stays_down_for_as_many_counts_as_the_operator_says(): void
    {
        foreach ([1 => [10, 0, 10], 4 => [10, 0]] as $counts => $sent) {
            config(['sales_channels.stock.allocation.deficit_block_cycles' => $counts]);
            $product = self::PRODUCT + $counts;
            $this->storeProduct($product);
            $this->providerFigure($product, 10, now()->subMinutes(30));
            $this->stockListing($this->account, $product, $this->torodLocation(), "BAR-$counts");
            $this->publish();
            $this->storeOrder($counts, $product, 12);
            $this->publish();
            DB::table('orders')->where('id', $counts)->update(['order_status' => 'canceled']);
            SalesChannelSyncState::updateOrCreate(['account_id' => $this->account->id, 'resource' => 'orders'], ['last_attempt_at' => now(), 'last_success_at' => now()]);
            $this->publish(times: 2);

            $this->assertSame($sent, $this->sent("BAR-$counts"), "$counts counts");
        }
    }

    public function test_what_a_channel_sold_lately_is_held_back_over_the_time_the_operator_says(): void
    {
        config(['sales_channels.stock.allocation.lag_window_minutes' => 20, 'sales_channels.sync.intervals.orders' => 5]);
        InventoryReservation::create([
            'reservation_key' => 'channel-order:1:1', 'location_id' => $this->torodLocation()->id, 'product_id' => self::PRODUCT, 'variant_key' => '', 'quantity' => 12,
            'state' => 'committed', 'committed_at' => now()->subMinutes(35), 'sales_channel' => 'trendyol', 'account_id' => $this->account->id, 'reserved_at' => now()->subMinutes(40),
        ]);
        $heldBack = function (int $rate, int $every): int {
            config(['sales_channels.stock.allocation.lag_rate_minutes' => $rate, 'sales_channels.stock.allocation.publish_interval_minutes' => $every]);

            return app(LagEstimator::class)->forAccounts($this->key(), [$this->account->id])[$this->account->id];
        };

        $this->assertSame([2, 4, 0], [$heldBack(120, 10), $heldBack(60, 10), $heldBack(30, 10)], 'sales of the last two hours, of the last one, of the last half hour');
        $this->assertSame([2, 7], [$heldBack(120, 30), $heldBack(120, 120)], 'a channel told every half hour, and one told every second hour');
    }

    public function test_the_orders_of_a_channel_are_fresh_for_as_many_minutes_as_the_operator_says(): void
    {
        SalesChannelSyncState::create(['account_id' => $this->account->id, 'resource' => 'orders', 'last_success_at' => now()->subMinutes(20)]);

        foreach ([15 => [$this->account->id], 30 => []] as $minutes => $stale) {
            config(['sales_channels.stock.allocation.order_fresh_minutes' => $minutes]);
            $this->assertSame($stale, app(OrderFreshness::class)->staleAccounts([$this->account->id]), "$minutes minutes");
        }
    }

    public function test_a_hold_is_called_old_after_the_days_of_the_operator(): void
    {
        $this->aHold(['state' => InventoryReservation::RESERVED, 'reserved_at' => now()->subDays(10)]);

        foreach ([7 => 1, 14 => 0] as $days => $old) {
            config(['sales_channels.stock.allocation.aged_hold_days' => $days]);
            $this->assertSame($old, $this->attention('attention_stock_aged_holds'), "$days days");
        }
    }

    public function test_changes_nobody_worked_are_called_late_after_the_seconds_of_the_operator(): void
    {
        $this->events(2);
        $this->travel(300)->seconds();

        foreach ([180 => 2, 600 => 0] as $seconds => $late) {
            config(['sales_channels.stock.outbox.behind_seconds' => $seconds]);
            $this->assertSame($late, $this->attention('attention_stock_changes_not_worked'), "$seconds seconds");
        }
    }

    public function test_what_a_dead_run_holds_is_taken_back_after_the_minutes_of_the_operator(): void
    {
        $this->events(1);
        app(StockEventOutbox::class)->claim();
        $this->travel(15)->minutes();

        foreach ([20 => 0, 10 => 1] as $minutes => $takenBack) {
            config(['sales_channels.stock.outbox.claim_timeout_minutes' => $minutes]);
            $this->assertSame($takenBack, app(StockEventOutbox::class)->reclaimAbandoned(), "$minutes minutes");
        }
    }

    public function test_a_change_that_failed_waits_as_many_seconds_as_the_operator_says(): void
    {
        foreach ([30, 90] as $seconds) {
            config(['sales_channels.stock.outbox.retry_seconds' => $seconds]);
            ChannelStockEvent::query()->delete();
            $this->events(1);
            app(StockEventOutbox::class)->retryLater([ChannelStockEvent::firstOrFail()->id], 'stock_event_batch_failed');
            $this->assertSame($seconds, (int) now()->diffInSeconds(ChannelStockEvent::firstOrFail()->available_at));
        }
    }

    public function test_a_pass_works_as_many_changes_as_the_operator_says(): void
    {
        $worked = static fn (): int => ChannelStockEvent::where('state', ChannelStockEvent::WORKED)->count();
        $this->events(6);

        config(['sales_channels.stock.outbox.batch' => 2]);
        app()->call([new DrainStockEvents(), 'handle']);
        $this->assertSame(2, $worked(), 'the job a change asks for');

        config(['sales_channels.stock.outbox.batch' => 3]);
        $this->artisan('channels:stock-events')->assertSuccessful();
        $this->assertSame(5, $worked(), 'the scheduled command');

        $this->artisan('channels:stock-events', ['--limit' => 1])->assertSuccessful();
        $this->assertSame(6, $worked(), 'a figure given by hand comes before it');
    }

    public function test_a_pass_writes_the_shops_own_number_only_while_the_operator_lets_it(): void
    {
        config(['sales_channels.stock.outbox.rewrite_storefront_stock_inline' => false]);
        $this->figure(20);
        $this->listing();
        $before = $this->ownNumber();
        $this->ingestOrder($this->account, 'TY-1', 'BAR-A', 3, status: ChannelOrderStatus::New);

        config(['sales_channels.stock.outbox.rewrite_storefront_stock' => false]);
        app()->call([new DrainStockEvents(), 'handle']);
        $this->assertSame($before, $this->ownNumber());

        ChannelStockEvent::query()->update(['state' => ChannelStockEvent::PENDING, 'claimed_at' => null, 'claimed_by' => null, 'available_at' => null]);
        config(['sales_channels.stock.outbox.rewrite_storefront_stock' => true]);
        app()->call([new DrainStockEvents(), 'handle']);
        $this->assertSame(17, $this->ownNumber());
    }

    public function test_what_is_over_is_kept_for_the_days_of_the_operator(): void
    {
        $this->events(1);
        ChannelStockEvent::query()->update(['state' => ChannelStockEvent::WORKED, 'worked_at' => now()->subDays(20)]);
        $this->aHold(['state' => InventoryReservation::RELEASED, 'reserved_at' => now()->subDays(21), 'released_at' => now()->subDays(20)]);

        foreach ([30 => 1, 10 => 0] as $days => $left) {
            config(['sales_channels.stock.allocation.released_reservation_days' => $days, 'sales_channels.stock.outbox.done_event_days' => $days]);
            $this->artisan('channels:prune')->assertSuccessful();
            $this->assertSame([$left, $left], [ChannelStockEvent::count(), InventoryReservation::count()], "$days days");
        }
    }

    #[DataProvider('markets')]
    public function test_the_own_warehouse_of_a_market_reads_what_the_operator_says_for_that_market(string $market): void
    {
        config(['gcc.storefronts.default_country' => 'SA', 'sales_channels.inventory.own_warehouse_source' => 'manual']);
        $shelf = $this->ownLocation();
        $shelf->setAttribute('storefront_country', $market);
        $reads = static function (?string $source) use ($market, $shelf): string {
            config(["sales_channels.inventory.own_warehouse_source_by_market.$market" => $source]);

            return app(LocationStockReader::class)->ownWarehouseSourceOf($shelf);
        };

        $this->assertSame(['manual', 'platform', 'manual'], [$reads(null), $reads('platform'), $reads('manual')]);
        config(['sales_channels.inventory.own_warehouse_source' => 'platform']);
        $this->assertSame(['platform', 'manual'], [$reads(null), $reads('manual')], 'the market comes before the platform');
    }

    public static function markets(): array
    {
        return ['SA' => ['SA'], 'AE' => ['AE'], 'KW' => ['KW'], 'QA' => ['QA'], 'BH' => ['BH'], 'OM' => ['OM']];
    }

    private function figure(int $quantity): void
    {
        $this->providerFigure(self::PRODUCT, $quantity, now()->subMinutes(30));
    }

    private function listing(): SalesChannelProductMapping
    {
        return $this->stockListing($this->account, self::PRODUCT, $this->torodLocation(), 'BAR-A');
    }

    private function key(): PoolKey
    {
        return new PoolKey($this->torodLocation()->id, self::PRODUCT);
    }

    private function publish(int $times = 1): void
    {
        for ($time = 0; $time < $times; $time++) {
            app(StockPricePublisher::class)->publishStock($this->account);
        }
    }

    /** @return list<int> the quantities the channel was sent for one listing, oldest first */
    private function sent(string $barcode = 'BAR-A'): array
    {
        return Http::recorded(static fn (Request $request): bool => str_contains($request->url(), 'price-and-inventory'))
            ->flatMap(static fn (array $pair): array => $pair[0]->data()['items'])->where('barcode', $barcode)->pluck('quantity')->values()->all();
    }

    private function events(int $howMany): void
    {
        for ($number = 0; $number < $howMany; $number++) {
            DB::transaction(fn () => app(StockEventOutbox::class)->record([new PoolKey($this->torodLocation()->id, self::PRODUCT + $number)], ChannelStockEvent::MANUAL));
        }
    }

    private function aHold(array $values): void
    {
        InventoryReservation::create($values + ['reservation_key' => 'channel-order:9:9', 'location_id' => $this->torodLocation()->id, 'product_id' => self::PRODUCT, 'variant_key' => '', 'quantity' => 1]);
    }

    private function attention(string $section): int
    {
        return (int) collect(app(StockAttention::class)->sections(SalesChannelAccount::all()))->firstWhere('title', translate($section))['total'];
    }

    private function ownNumber(): int
    {
        return (int) DB::table('products')->where('id', self::PRODUCT)->value('current_stock');
    }
}
