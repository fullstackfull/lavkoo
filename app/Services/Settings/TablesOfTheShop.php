<?php

namespace App\Services\Settings;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the shop has a table yet. A table that was found once is not looked for again: the answer is kept beside the settings, and put away when a
 * migration ran. That a table is missing is never remembered, since it may be there with the next question.
 */
final class TablesOfTheShop
{
    private const KEPT_AS = '_tables_found_of_';
    private const KEPT_FOR = 21600;

    /** @var array<string, true>|null */
    private ?array $found = null;

    public function has(string $table): bool
    {
        $this->found ??= Cache::get(self::key(), []);

        if (!isset($this->found[$table])) {
            if (!Schema::hasTable($table)) {
                return false;
            }
            $this->found[$table] = true;
            Cache::put(self::key(), $this->found, self::KEPT_FOR);
        }

        return true;
    }

    public function forget(): void
    {
        $this->found = null;
        Cache::forget(self::key());
    }

    private static function key(): string
    {
        return self::KEPT_AS . md5(Schema::getConnection()->getName() . ':' . Schema::getConnection()->getDatabaseName());
    }
}
