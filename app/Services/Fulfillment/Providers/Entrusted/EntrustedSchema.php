<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Services\Settings\TablesOfTheShop;

/** Has this database the tables of the companies spoken to directly? Until it has, there is no account of them and nothing of them exists for the shop. */
final class EntrustedSchema
{
    public static function ready(): bool
    {
        return app(TablesOfTheShop::class)->has('entrusted_money_lines');
    }

    public static function flush(): void
    {
        app(TablesOfTheShop::class)->forget();
    }
}
