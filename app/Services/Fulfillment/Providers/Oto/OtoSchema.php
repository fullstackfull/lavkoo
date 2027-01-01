<?php

namespace App\Services\Fulfillment\Providers\Oto;

use Illuminate\Support\Facades\Schema;

/** Has this database the tables of OTO? Until it has, there is no account and nothing of OTO exists for the shop. */
final class OtoSchema
{
    /** @var array<string, bool> */
    private static array $has = [];

    public static function ready(): bool
    {
        return self::has('oto_account_bindings');
    }

    public static function has(string $table): bool
    {
        return (self::$has[$table] ?? false) ?: self::$has[$table] = Schema::hasTable($table);
    }

    public static function flush(): void
    {
        self::$has = [];
    }
}
