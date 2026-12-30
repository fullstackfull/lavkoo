<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Services\PlatformAdmin\PlatformAdminAuditChain;

/**
 * The seal of one line of the panel's audit trail: an HMAC of everything the line says, made with the key of the application, which whoever changes the
 * database does not have. It is made while the line is written and asks the database nothing.
 *
 * The seal of a line begins with the second it was written in, because the time in the line itself is read by the time zone of the database of that day. Then
 * comes the mark of the key it was made with, so that a shop that has changed its APP_KEY reads "made with another key" and not "changed".
 */
final class TrailSeal
{
    public const COLUMN = 'seal';

    /** What says nothing about the deed: the number the database gives, the seal itself and a time that is only ever the one of writing. */
    private const NOT_SAID = ['id', self::COLUMN, self::MOMENT, 'updated_at'];

    /** The second a line was written in as the database itself counts it, where it was asked for. */
    public const MOMENT = 'moment_of_the_line';

    /** A time zone moves a clock by quarters of an hour, and none is further from another than this. */
    private const FURTHEST = 26 * 3600;

    private const LISTS = ['before', 'after', 'context'];

    public static function put(AuditLog $line): void
    {
        $now = $line->freshTimestamp();
        $line->setCreatedAt($now);
        $second = (string) $now->getTimestamp();
        $line->setAttribute(self::COLUMN, $second . ':' . self::over(text: self::textOf(row: (object) $line->getAttributes(), moment: $second)));
    }

    /** True when it holds, false when the line was changed, and null when there is no seal or no key here that made it. */
    public static function holds(object $row): ?bool
    {
        if (blank($row->{self::COLUMN} ?? null)) {
            return null;
        }

        [$second, $seal] = explode(':', $row->{self::COLUMN}, 2) + [1 => ''];
        $holds = self::isOver(seal: $seal, text: self::textOf(row: $row, moment: $second));

        return $holds === true ? self::secondsOff(row: $row) !== null : $holds;
    }

    /** How far the time in a line is from the second it was written in; null when no time zone explains it, which is a changed time. */
    public static function secondsOff(object $row): ?int
    {
        $written = (int) $row->{self::COLUMN};
        $read = (string) ($row->created_at ?? '');
        if ($read === date('Y-m-d H:i:s', $written)) {
            return 0;
        }

        $off = $read === '' ? 1 : (int) strtotime($read) - $written;

        return $off % 900 === 0 && abs($off) <= self::FURTHEST ? $off : null;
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
    public static function textOf(object $row, ?string $moment = null): string
    {
        $said = [];
        $row = (object) (['created_at' => $moment ?? $row->{self::MOMENT} ?? $row->created_at ?? null] + (array) $row);

        // What is empty is left out, so that a column added later does not change what the lines of before say.
        foreach (array_diff_key((array) $row, array_flip(self::NOT_SAID)) as $column => $value) {
            if ($value !== null) {
                $list = in_array($column, self::LISTS, true) ? json_decode((string) $value, true) : null;
                $said[$column] = is_array($list) ? PlatformAdminAuditChain::keysSortedAtEveryDepth(value: $list) : (string) $value;
            }
        }
        ksort($said);

        return json_encode($said, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    private static function markOf(string $key): string
    {
        return substr(hash_hmac('sha256', 'the mark of a key', $key), 0, 12);
    }
}
