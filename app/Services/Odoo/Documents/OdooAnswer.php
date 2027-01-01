<?php

namespace App\Services\Odoo\Documents;

use App\Services\Odoo\Data\RemoteRecord;
use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonImmutable;

/** Reads the values Odoo gives: `false` stands for empty, and a link is a pair of its number and its name. */
final class OdooAnswer
{
    public static function id(RemoteRecord $record, string $field): ?int
    {
        $value = $record->values[$field] ?? null;
        $id = is_array($value) ? ($value[0] ?? null) : $value;

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    public static function text(RemoteRecord $record, string $field): ?string
    {
        $value = $record->values[$field] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** The name beside the number of a link. */
    public static function name(RemoteRecord $record, string $field): ?string
    {
        $value = $record->values[$field] ?? null;

        return is_array($value) && is_string($value[1] ?? null) ? $value[1] : null;
    }

    public static function day(RemoteRecord $record, string $field): ?string
    {
        $text = self::text(record: $record, field: $field);

        return $text === null ? null : CarbonImmutable::parse($text)->toDateString();
    }

    /** Null where Odoo did not give it, which is not zero. */
    public static function money(RemoteRecord $record, string $field): ?Money
    {
        $value = $record->values[$field] ?? null;

        return is_numeric($value) ? Money::of($value) : null;
    }
}
