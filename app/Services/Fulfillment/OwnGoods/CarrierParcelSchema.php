<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Services\Settings\TablesOfTheShop;

/** Has this database the parcels any carrier can take? Until it has, no such parcel exists and nothing looks for one. */
final class CarrierParcelSchema
{
    public static function ready(): bool
    {
        return app(TablesOfTheShop::class)->has('carrier_goods_clearances');
    }

    public static function flush(): void
    {
        app(TablesOfTheShop::class)->forget();
    }
}
