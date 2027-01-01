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

/** What the writes of an expense share. */
abstract readonly class ExpenseWrite implements OdooWrite
{
    /** @param array<string, mixed> $values */
    public function __construct(protected OdooScope $scope, protected LocalRef $local, protected array $values)
    {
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
