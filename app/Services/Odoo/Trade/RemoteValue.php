<?php

namespace App\Services\Odoo\Trade;

use App\Services\Money\DecimalAmount;
use App\Services\Odoo\Data\RemoteRecord;

/** Reads a value the way Odoo writes it: `false` is an empty field, a link is `[id, label]`, and an amount is decimal text. A field that did not come is not an empty field. */
final class RemoteValue
{
    public static function came(RemoteRecord $record, string $field): bool
    {
        return array_key_exists($field, $record->values);
    }

    public static function text(RemoteRecord $record, string $field): ?string
    {
        $value = $record->values[$field] ?? null;
        $text = is_scalar($value) && !is_bool($value) ? trim((string) $value) : '';

        return $text === '' ? null : $text;
    }

    public static function id(RemoteRecord $record, string $field): ?int
    {
        $value = $record->values[$field] ?? null;
        $id = is_array($value) ? ($value[0] ?? null) : $value;

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    public static function label(RemoteRecord $record, string $field): ?string
    {
        $value = $record->values[$field] ?? null;

        return is_array($value) && is_string($value[1] ?? null) && trim($value[1]) !== '' ? trim($value[1]) : null;
    }

    /** @return list<int> */
    public static function ids(RemoteRecord $record, string $field): array
    {
        $value = $record->values[$field] ?? [];

        return is_array($value) ? array_values(array_map(intval(...), array_filter($value, is_numeric(...)))) : [];
    }

    public static function amount(RemoteRecord $record, string $field): ?string
    {
        $value = $record->values[$field] ?? null;

        return is_string($value) || is_int($value) || is_float($value) ? DecimalAmount::canonical($value) : null;
    }

    public static function yes(RemoteRecord $record, string $field): bool
    {
        return in_array($record->values[$field] ?? false, [true, 1, '1'], true);
    }

    public static function flag(RemoteRecord $record, string $field): string
    {
        return self::yes(record: $record, field: $field) ? '1' : '0';
    }
}
