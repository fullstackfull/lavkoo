<?php

namespace App\Services\Payments\Engine;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Schema;

/** Whether a table of the engine is there yet. A yes is remembered; a no is asked again, so a worker notices the migration without a restart. */
#[Singleton]
final class EngineTables
{
    /** @var array<string, true> */
    private array $there = [];

    public function has(string ...$tables): bool
    {
        foreach ($tables as $table) {
            if (!isset($this->there[$table])) {
                if (!Schema::hasTable($table)) {
                    return false;
                }
                $this->there[$table] = true;
            }
        }

        return true;
    }

    public function hasColumn(string $table, string $column): bool
    {
        $key = $table . '.' . $column;
        if (!isset($this->there[$key])) {
            if (!Schema::hasColumn($table, $column)) {
                return false;
            }
            $this->there[$key] = true;
        }

        return true;
    }
}
