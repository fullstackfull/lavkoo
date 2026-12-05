<?php

namespace Tests\Support;

use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\Inventory\PoolKey;
use App\Services\SalesChannels\Publishing\DirtyPoolRun;

/**
 * The real `DirtyPoolRun`, with the pool keys it was handed written down on the way through.
 *
 * `StockEventDrain` works out each event's market and hands over POOL KEYS; what it then publishes is the publisher's business. So the only
 * honest place to read the market the drain decided on is the hand-over, and reading it from here keeps the publisher's own behaviour
 * exactly as it is -- `parent::runFor()` does the work.
 *
 * Needed because counting pools cannot see a wrong market: two events for two products make two pool keys whichever market is written on
 * them, so a drain that stamped every pool with the market in force would still answer "two pools". That mutation came back inert and this
 * class is the answer to it.
 */
final class RecordsThePoolsItWasGiven extends DirtyPoolRun
{
    /** @var list<PoolKey> */
    public static array $given = [];

    public static function forget(): void
    {
        self::$given = [];
    }

    /** @return list<string> the market written on each pool handed over, in the order they were given */
    public static function marketsHandedOver(): array
    {
        return array_map(static fn (PoolKey $key): string => $key->market, self::$given);
    }

    public function runFor(iterable $keys, ?SalesChannelAccount $only = null): array
    {
        $pools = is_array($keys) ? $keys : iterator_to_array($keys);
        self::$given = [...self::$given, ...array_values($pools)];

        return parent::runFor($pools, $only);
    }
}
