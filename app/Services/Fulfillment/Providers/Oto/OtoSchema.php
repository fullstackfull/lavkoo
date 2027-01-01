<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Services\Settings\TablesOfTheShop;

/** Has this database the tables of OTO? Until it has, there is no account and nothing of OTO exists for the shop. */
final class OtoSchema
{
    public static function ready(): bool
    {
        return self::has('oto_return_units');
    }

    public static function has(string $table): bool
    {
        return app(TablesOfTheShop::class)->has($table);
    }

    public static function flush(): void
    {
        app(TablesOfTheShop::class)->forget();
    }
}
