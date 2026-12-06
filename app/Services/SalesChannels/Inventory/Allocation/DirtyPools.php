<?php

namespace App\Services\SalesChannels\Inventory\Allocation;

use App\Models\InventoryPool;
use App\Services\SalesChannels\Inventory\PoolKey;
use Illuminate\Support\Facades\DB;

/**
 * The pools whose promises changed since their division was last worked out. An order that is imported, changed or cancelled marks its pools; the quick run after an order
 * import works them out and sends what lowers a quantity. Marking never waits for a division being worked out (it only sets a time), and a mark made while a division is being
 * worked out survives it. With the division switched off nothing is marked.
 */
class DirtyPools
{
    /**
     * A mark is an UPSERT, so it INSERTS when the pool has no row yet, and an insert into the unique key on
     * (product, variant, location, market) locks that key's GAP until the statement commits. Several processes marking
     * NEIGHBOURING keys into one gap form a lock cycle, and InnoDB answers the victim 1213 instead of letting both
     * through. Measured, not reasoned about: `CountryPoolPublishTest::test_four_processes_buying_and_dividing_in_two
     * _markets_never_show_a_market_more_than_it_holds` lost its Saudi buyer to exactly that on MariaDB 10.11.14, one run
     * in five, with `insert into inventory_pools ... dirty_at ...` in the message. The same gap is why
     * {@see PoolAllocationService::ensureRow} and {@see PoolSettings::save} already carry `attempts: 5` on their own
     * inserts; marking had nothing.
     *
     * `attempts: 5` here, the same bound as those two and no higher: a mark only writes a time, so a retry is the same
     * work again and the winner's row is simply updated.
     *
     * **This retry reaches a caller that marks OUTSIDE a transaction of its own, and only that caller.** Inside one,
     * Laravel rethrows a concurrency error as a `DeadlockException` without retrying
     * ({@see \Illuminate\Database\Concerns\ManagesTransactions::handleTransactionException}), because InnoDB has
     * already rolled the whole outer transaction back and a savepoint cannot bring it back. So every caller that marks
     * inside its own transaction carries the attempts ITSELF, and all three do: {@see \App\Services\SalesChannels\Inventory\ChannelOrderReservations::sync},
     * {@see PoolSettings::save} and `ChannelProductController::settings`. A new caller has to be one or the other.
     *
     * @param iterable<PoolKey> $keys
     */
    public function mark(iterable $keys): void
    {
        if (!config('sales_channels.stock.allocation.enabled')) {
            return;
        }
        foreach ($keys as $key) {
            DB::transaction(
                fn (): int => DB::table('inventory_pools')->upsert(
                    [$key->poolColumns() + ['dirty_at' => now(), 'created_at' => now(), 'updated_at' => now()]],
                    PoolKey::poolUniqueBy(),
                    ['dirty_at', 'updated_at'],
                ),
                attempts: 5,
            );
        }
    }

    /** @return list<PoolKey> the oldest mark first */
    public function pending(int $limit = 500): array
    {
        return InventoryPool::whereNotNull('dirty_at')->orderBy('dirty_at')->orderBy('id')->limit($limit)->get()
            ->map(static fn (InventoryPool $pool): PoolKey => self::keyOf($pool))->all();
    }

    /** The row's own market, not the product's: a pool is worked out again as the market it was marked under, whatever the product says now. */
    private static function keyOf(InventoryPool $pool): PoolKey
    {
        return new PoolKey(
            locationId: (int) $pool->location_id,
            productId: (int) $pool->product_id,
            variantKey: (string) $pool->variant_key,
            market: (string) ($pool->storefront_country ?? PoolKey::DEFAULT_MARKET),
        );
    }
}
