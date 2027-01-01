<?php

namespace App\Services\Fulfillment\OwnGoods;

use Illuminate\Support\Facades\Schema;

/** Has this database the parcels any carrier can take? Until it has, no such parcel exists and nothing looks for one. */
final class CarrierParcelSchema
{
    private static bool $isReady = false;

    public static function ready(): bool
    {
        return self::$isReady = self::$isReady || Schema::hasTable('carrier_goods_clearances');
    }

    public static function flush(): void
    {
        self::$isReady = false;
    }
}
