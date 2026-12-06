<?php

namespace Tests\Feature\SalesChannels;

use App\Models\SalesChannelProductMapping;
use App\Services\SalesChannels\Inventory\Allocation\DirtyPools;
use App\Services\SalesChannels\Inventory\Allocation\PoolSettings;
use App\Services\SalesChannels\Inventory\ChannelOrderReservations;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use App\Services\SalesChannels\Inventory\PoolKey;
use Carbon\CarbonImmutable;
use Illuminate\Database\DeadlockException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsRemoteOrders;
use Tests\Support\BuildsStockPools;

/**
 * A pool's mark is an UPSERT into the unique key of `inventory_pools`, and an insert into that key's gap can lose a deadlock to another
 * process marking a neighbouring key: measured on MariaDB 10.11.14 in `CountryPoolPublishTest`, one run in five, and on MySQL 8 in CI.
 *
 * {@see DirtyPools::mark} now retries, but a retry inside a transaction is NOT a retry: Laravel rethrows a concurrency error from a nested
 * transaction, because InnoDB has already rolled the outer one back. So the three writers that mark inside their own transaction have to
 * carry the attempts themselves, and this file holds each of them to it. The deadlock is INJECTED rather than raced, so these cases are
 * deterministic and run on every engine: what they measure is the caller's retry, not the engine's locking.
 *
 * What must hold for each: the save is not lost, the pool IS marked, the audit tells the truth about what the value was BEFORE (a retry
 * starts from a model the rolled-back attempt already filled, so a `before` read without a refresh would quote the attempt that never
 * happened), and nothing is written twice.
 */
class AMarkLostToADeadlockIsNotLostTest extends AdminSalesChannelsTestCase
{
    use BuildsRemoteOrders;
    use BuildsStockPools;

    private const PRODUCT = 50;

    /** How many times the injected `mark()` was called: 2 means the first was refused and the caller came back. */
    private int $marks = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00 UTC'));
        app(InventoryLocationService::class)->ensureDefaults();
        $this->storeProduct(self::PRODUCT);
        $this->buildAuditLog();
        Http::fake();
    }

    /**
     * The real `DirtyPools`, except that its FIRST mark is refused the way InnoDB refuses the victim of a deadlock. Everything after it
     * marks for real, so a caller that retries ends with the mark it would have had and a caller that does not ends with none.
     */
    private function refuseTheFirstMark(): void
    {
        $this->app->instance(DirtyPools::class, new class($this) extends DirtyPools {
            public function __construct(private readonly AMarkLostToADeadlockIsNotLostTest $test)
            {
            }

            public function mark(iterable $keys): void
            {
                if ($this->test->countAMark() === 1) {
                    throw new DeadlockException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction');
                }
                parent::mark($keys);
            }
        });
    }

    /** @internal for the anonymous class above */
    public function countAMark(): int
    {
        return ++$this->marks;
    }

    private function auditRows(string $action): array
    {
        return DB::table('audit_logs')->where('action', $action)->get()->all();
    }

    public function test_a_deadlock_on_the_mark_does_not_lose_a_pool_settings_save(): void
    {
        $key = new PoolKey($this->torodLocation()->id, self::PRODUCT);
        $this->refuseTheFirstMark();

        $pool = app(PoolSettings::class)->save($key, ['storefront_reserve_mode' => 'percent', 'storefront_reserve_value' => 40, 'safety_buffer' => 3], adminId: 1);

        $this->assertSame(2, $this->marks, 'the first mark was refused and the save came back for it');
        $this->assertSame(['percent', 40, 3], [$pool->storefront_reserve_mode, $pool->storefront_reserve_value, $pool->safety_buffer], 'the settings the admin typed are stored');
        $this->assertSame([(string) $key], array_map('strval', app(DirtyPools::class)->pending()), 'and the pool is marked, so its division is worked out again');

        $audit = $this->auditRows('sales_channel.pool_settings_changed');
        $this->assertCount(1, $audit, 'the attempt that was rolled back left no audit row of its own');
        $this->assertNull(json_decode($audit[0]->before, true)['storefront_reserve_mode'], 'and the row it did leave says what the value was before the save, not after the rolled-back attempt');
        $this->assertSame(1, DB::table('channel_stock_events')->count(), 'one outbox row, written in the same transaction as the settings');
    }

    public function test_a_deadlock_on_the_mark_does_not_lose_a_listing_settings_save(): void
    {
        $listing = $this->stockListing($this->trendyolAccount(), self::PRODUCT, $this->torodLocation(), 'BAR-1', ['inventory_publish' => false]);
        $this->refuseTheFirstMark();

        $this->from(route('admin.sales-channels.products.index'))
            ->post(route('admin.sales-channels.products.settings', $listing), [
                'price_source' => 'internal',
                'stock_location_id' => $listing->stock_location_id,
                'inventory_publish' => 1,
                'safety_buffer' => 7,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, $this->marks, 'the first mark was refused and the request came back for it');
        $saved = SalesChannelProductMapping::findOrFail($listing->id);
        $this->assertSame([true, 7], [(bool) $saved->inventory_publish, (int) $saved->safety_buffer], 'the settings the admin typed are stored');
        $this->assertSame(
            [(string) new PoolKey($this->torodLocation()->id, self::PRODUCT)],
            array_map('strval', app(DirtyPools::class)->pending()),
            'and the listing is not left saved with its pool unmarked, which is the whole point: the channels would never be divided by the new setting',
        );

        $audit = $this->auditRows('sales_channel.listing_settings_changed');
        $this->assertCount(1, $audit, 'one audit row, not one per attempt');
        $this->assertFalse(
            (bool) json_decode($audit[0]->before, true)['inventory_publish'],
            'and its `before` is the value the listing really had, which is only true because the retry refreshes the model it was handed',
        );
        $this->assertSame(1, DB::table('channel_stock_events')->count(), 'one outbox row');
    }

    public function test_a_deadlock_on_the_mark_does_not_lose_an_orders_holds(): void
    {
        $account = $this->trendyolAccount();
        $this->stockListing($account, self::PRODUCT, $this->torodLocation(), 'BAR-1');
        $mapping = $this->ingestOrder($account, 'ORD-1', 'BAR-1', 2);
        // The channel cancelled one of the two units, which is what gives the sweep something to bring into line: with the holds already
        // matching the order it returns before it marks anything, and there would be no retry to measure.
        $mapping->lines()->update(['quantity_cancelled' => 1]);
        $this->refuseTheFirstMark();

        app(ChannelOrderReservations::class)->sync($mapping->fresh());

        $this->assertSame(2, $this->marks, 'the first mark was refused and the sweep came back for it');
        $this->assertSame(
            [(string) new PoolKey($this->torodLocation()->id, self::PRODUCT)],
            array_map('strval', app(DirtyPools::class)->pending()),
            'the order sweep keeps its mark: without it the channels keep showing units the order has taken',
        );
    }
}
