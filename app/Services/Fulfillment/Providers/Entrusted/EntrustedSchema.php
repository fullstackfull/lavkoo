<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use Illuminate\Support\Facades\Schema;

/** Has this database the tables of the companies spoken to directly? Until it has, there is no account of them and nothing of them exists for the shop. */
final class EntrustedSchema
{
    private static bool $isReady = false;

    public static function ready(): bool
    {
        return self::$isReady = self::$isReady || Schema::hasTable('entrusted_money_lines');
    }

    public static function flush(): void
    {
        self::$isReady = false;
    }
}
