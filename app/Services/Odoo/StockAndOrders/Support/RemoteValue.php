<?php

namespace App\Services\Odoo\StockAndOrders\Support;

/** How Odoo writes a link in an answer: `false`, a number, or the number with the name. */
final class RemoteValue
{
    public static function id(mixed $value): ?int
    {
        $id = is_array($value) ? ($value[0] ?? null) : $value;

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    public static function name(mixed $value): ?string
    {
        return is_array($value) && isset($value[1]) ? (string) $value[1] : null;
    }

    public static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
