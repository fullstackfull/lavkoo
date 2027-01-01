<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Services\Settings\TablesOfTheShop;

/** Has this database the tables of the direct carriers? Until it has, no parcel of theirs exists and nobody else is asked about one. */
final class DirectSchema
{
    public static function ready(): bool
    {
        return app(TablesOfTheShop::class)->has('direct_file_rows');
    }

    public static function flush(): void
    {
        app(TablesOfTheShop::class)->forget();
    }
}
