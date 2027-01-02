<?php

namespace App\Services\Odoo\Purchases;

use App\Services\OperationalCosts\Support\Money;
use InvalidArgumentException;

/** Reads what Odoo answers for a field: a record of another model comes as `[id, name]`, an empty one as false, an amount as a decimal. */
final class RemoteValue
{
    public static function id(mixed $value): ?int
    {
        $id = is_array($value) ? ($value[0] ?? null) : $value;

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    /** The name of the record a field points at, which for a currency is its code. */
    public static function name(mixed $value): string
    {
        return is_array($value) ? self::text($value[1] ?? null) : '';
    }

    public static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) ? trim((string) $value) : '';
    }

    public static function money(mixed $value): ?Money
    {
        try {
            return is_string($value) || is_int($value) || is_float($value) ? Money::of($value) : null;
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public static function same(mixed $wanted, mixed $found): bool
    {
        return match (true) {
            is_array($wanted) => in_array(self::text($found), $wanted, true),
            $wanted instanceof Money => self::money($found)?->minus($wanted)->abs()->compareTo('0.0005') <= 0 && self::money($found) !== null,
            is_int($wanted) => self::id($found) === $wanted,
            default => mb_strtolower(self::text($found)) === mb_strtolower((string) $wanted),
        };
    }
}
