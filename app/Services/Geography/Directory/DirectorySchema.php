<?php

namespace App\Services\Geography\Directory;

use Illuminate\Support\Facades\Schema;

/** Whether this database has the directory: the code is there before its migrations have run. */
final class DirectorySchema
{
    private static bool $isThere = false;

    public static function isThere(): bool
    {
        return self::$isThere = self::$isThere || (Schema::hasTable('geo_places') && Schema::hasTable('geo_releases'));
    }

    public static function forget(): void
    {
        self::$isThere = false;
    }
}
