<?php

namespace App\Services\Geography\Directory;

use App\Services\Settings\TablesOfTheShop;

/** Whether this database has the directory: the code is there before its migrations have run. */
final class DirectorySchema
{
    public static function isThere(): bool
    {
        $tables = app(TablesOfTheShop::class);

        return $tables->has('geo_places') && $tables->has('geo_releases');
    }

    public static function forget(): void
    {
        app(TablesOfTheShop::class)->forget();
    }
}
