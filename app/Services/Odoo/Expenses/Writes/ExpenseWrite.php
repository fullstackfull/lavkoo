<?php

namespace App\Services\Odoo\Expenses\Writes;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\OperationalCosts\Support\Money;
use InvalidArgumentException;

/** What the writes of an expense share. The reference that finds an earlier attempt names this shop and the expense, so number 100 of two shops is never one thing. */
abstract readonly class ExpenseWrite implements OdooWrite
{
    /** @param array<string, mixed> $values */
    public function __construct(protected OdooScope $scope, protected LocalRef $local, protected array $values)
    {
    }

    public static function mark(OdooScope $scope, int|string $expenseId): string
    {
        return $scope->installation . '/expense/' . $expenseId;
    }

    /** The number of the expense a mark of this shop names; null for anything else. */
    public static function expenseOf(OdooScope $scope, mixed $mark): ?int
    {
        $pattern = '~^' . preg_quote($scope->installation . '/expense/', '~') . '(\d+)$~';

        return is_string($mark) && preg_match($pattern, trim(strip_tags($mark)), $found) === 1 ? (int) $found[1] : null;
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Expenses;
    }

    public function method(): string
    {
        return 'create';
    }

    public function on(): ?RemoteRef
    {
        return null;
    }

    public function of(): LocalRef
    {
        return $this->local;
    }

    public function values(): array
    {
        return $this->values;
    }

    public function needsApproval(): ?string
    {
        return null;
    }

    /** Odoo names a record it points to as a pair of number and name. */
    public static function idOf(mixed $value): ?int
    {
        $id = is_array($value) ? ($value[0] ?? null) : $value;

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    protected static function isTheAmount(RemoteRecord $found, string $field, string $amount): bool
    {
        try {
            return Money::of((string) ($found->values[$field] ?? ''))->equals($amount);
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
