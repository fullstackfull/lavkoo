<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Services\PlatformAdmin\PlatformAdminAuditChain;

/**
 * The seal of one line of the panel's audit trail: an HMAC of everything the line says, made with the key of the application, which whoever changes the
 * database does not have. It is made while the line is written and asks the database nothing.
 *
 * A seal begins with the mark of the key it was made with, so that a shop that has changed its APP_KEY reads "made with another key" and not "changed".
 */
final class TrailSeal
{
    public const COLUMN = 'seal';

    private const COLUMNS = [
        'actor_type', 'actor_id', 'actor_name', 'action', 'subject_type', 'subject_id', 'before', 'after', 'context', 'ip_address', 'user_agent',
        'storefront_country', 'legal_entity_id', 'created_at',
    ];

    private const LISTS = ['before', 'after', 'context'];

    public static function put(AuditLog $line): void
    {
        $line->setCreatedAt($line->freshTimestamp());
        $line->setAttribute(self::COLUMN, self::over(text: self::textOf(row: (object) $line->getAttributes())));
    }

    /** True when it holds, false when the line was changed, and null when there is no seal or no key here that made it. */
    public static function holds(object $row): ?bool
    {
        return blank($row->{self::COLUMN} ?? null) ? null : self::isOver(seal: $row->{self::COLUMN}, text: self::textOf(row: $row));
    }

    public static function over(string $text): string
    {
        $key = (string) config('app.key');

        return self::markOf(key: $key) . ':' . hash_hmac('sha256', $text, $key);
    }

    public static function isOver(string $seal, string $text): ?bool
    {
        foreach ([(string) config('app.key'), ...(array) config('app.previous_keys', [])] as $key) {
            if (str_starts_with($seal, self::markOf(key: $key) . ':')) {
                return hash_equals(self::markOf(key: $key) . ':' . hash_hmac('sha256', $text, $key), $seal);
            }
        }

        return null;
    }

    /** What a line says, the same whichever engine gives it back: numbers may arrive as text, and a JSON column in another order. */
    public static function textOf(object $row): string
    {
        $said = [];

        foreach (self::COLUMNS as $column) {
            $value = $row->{$column} ?? null;
            $list = in_array($column, self::LISTS, true) && $value !== null ? json_decode((string) $value, true) : null;
            $said[$column] = is_array($list) ? PlatformAdminAuditChain::keysSortedAtEveryDepth(value: $list) : ($value === null ? null : (string) $value);
        }

        return json_encode($said, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    private static function markOf(string $key): string
    {
        return substr(hash_hmac('sha256', 'the mark of a key', $key), 0, 12);
    }
}
