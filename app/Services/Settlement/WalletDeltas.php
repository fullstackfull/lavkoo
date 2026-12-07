<?php

namespace App\Services\Settlement;

use Illuminate\Database\Query\Builder;

/**
 * What one delivery moves on one wallet row, gathered column by column and applied as a single statement.
 *
 * The settlement used to read a wallet, work the new total out in PHP and write the whole figure back, once per column group and
 * outside any transaction. Two deliveries of one shop settled at the same instant each computed from the same stale read, so one of the
 * two credits was overwritten and the money vanished without an error anywhere. Gathering the DELTAS and applying them with
 * `incrementEach()` makes each column `column = column + ?` in the database, which is the one form two sessions can both apply.
 */
final class WalletDeltas
{
    /** @var array<string, float> */
    private array $byColumn = [];

    public function add(string $column, mixed $amount): void
    {
        $amount = (float) ($amount ?? 0);

        if ($amount === 0.0) {
            return;
        }

        $this->byColumn[$column] = ($this->byColumn[$column] ?? 0.0) + $amount;
    }

    public function areEmpty(): bool
    {
        return $this->byColumn === [];
    }

    /** @return array<string, float> */
    public function all(): array
    {
        return $this->byColumn;
    }

    /** One UPDATE that adds every gathered figure to the column it belongs to, and nothing at all when there is nothing to add. */
    public function applyTo(Builder $row): void
    {
        if ($this->areEmpty()) {
            return;
        }

        $row->incrementEach($this->byColumn, ['updated_at' => now()]);
    }
}
