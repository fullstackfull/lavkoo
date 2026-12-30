<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Rows gathered by table and written many at a time, with their ids given out here so that rows can name each other before either is written. */
final class Rows
{
    private const AT_A_TIME = 400;

    /** Columns the platform's own first dump has and the dump of another shop may lack. No code of the platform reads them, so they are left out where they are not there. */
    private const NOT_IN_EVERY_SHOP = ['admins' => ['f_name', 'l_name'], 'categories' => ['status'], 'sellers' => ['country_code'], 'users' => ['country_code'], 'seller_staff' => ['phone']];

    /** @var array<string, array<string, true>> */
    private array $leftOut = [];

    /** @var array<string, list<array<string, mixed>>> */
    private array $waiting = [];

    /** @var array<string, int> */
    private array $nextId = [];

    /** @var array<string, int> */
    private array $written = [];

    /** @param array<string, mixed> $row the same columns for every row of one table */
    public function add(string $table, array $row): int
    {
        $row = ['id' => $this->idFor($table), ...$row];
        $this->waiting[$table][] = $row;

        if (count($this->waiting[$table]) >= self::AT_A_TIME) {
            $this->write($table);
        }

        return $row['id'];
    }

    public function idFor(string $table): int
    {
        $this->nextId[$table] ??= (int) DB::table($table)->max('id') + 1;

        return $this->nextId[$table]++;
    }

    /** An order's number is not one more than the last row alone: the shop counts its orders from a hundred thousand. */
    public function startAt(string $table, int $first): void
    {
        $this->nextId[$table] = max($first, (int) DB::table($table)->max('id') + 1);
    }

    /** @param array<string, mixed> $row a row whose table has no number of its own or gives it out itself */
    public function addWithoutId(string $table, array $row): void
    {
        $this->waiting[$table][] = $row;

        if (count($this->waiting[$table]) >= self::AT_A_TIME) {
            $this->write($table);
        }
    }

    public function writeAll(): void
    {
        foreach (array_keys($this->waiting) as $table) {
            $this->write($table);
        }
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        ksort($this->written);

        return $this->written;
    }

    private function write(string $table): void
    {
        $rows = $this->waiting[$table] ?? [];
        $this->waiting[$table] = [];

        if ($rows !== []) {
            DB::table($table)->insert(array_map(fn (array $row): array => array_diff_key($row, $this->leftOutOf($table)), $rows));
            $this->written[$table] = ($this->written[$table] ?? 0) + count($rows);
        }
    }

    /** @return array<string, true> */
    private function leftOutOf(string $table): array
    {
        return $this->leftOut[$table] ??= array_fill_keys(array_filter(self::NOT_IN_EVERY_SHOP[$table] ?? [], static fn (string $column): bool => !Schema::hasColumn($table, $column)), true);
    }
}
