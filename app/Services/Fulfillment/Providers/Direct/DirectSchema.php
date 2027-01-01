<?php

namespace App\Services\Fulfillment\Providers\Direct;

use Illuminate\Support\Facades\Schema;

/** Has this database the tables of the direct carriers? Until it has, no parcel of theirs exists and nobody else is asked about one. */
final class DirectSchema
{
    private static bool $isThere = false;

    public static function ready(): bool
    {
        return self::$isThere = self::$isThere || Schema::hasTable('direct_file_rows');
    }

    public static function flush(): void
    {
        self::$isThere = false;
    }
}
