<?php

namespace App\Services\PlatformAdmin\Management;

use App\Exceptions\PlatformAdminApiException;

/**
 * A row as a phone read it, in one short word (F-048): what a change of an offer, a coupon or a set of products is sent back with, so that a row somebody
 * else changed meanwhile is not written over. A repeat of a change that was already made finds the row as it wants it, and changes nothing.
 */
final class PlatformRowStamp
{
    public const LIMIT = 40;

    /** @param array<string, mixed> $figures everything of the row a person decides by, and nothing that moves by itself */
    public static function of(array $figures): string
    {
        return sha1((string) json_encode($figures));
    }

    /**
     * Whether there is something to write.
     *
     * @param array<string, mixed> $stands
     * @param array<string, mixed> $wanted the members of `$stands` that are to change, in the same form
     * @param array<string, mixed> $current what a refused phone is told
     *
     * @throws PlatformAdminApiException when the row is neither as it was read nor as it is asked to be
     */
    public static function hasSomethingToChange(string $what, string $stamp, array $stands, array $wanted, array $current): bool
    {
        if (self::of(figures: $stands) === self::of(figures: array_replace($stands, $wanted))) {
            return false;
        }

        return hash_equals(self::of(figures: $stands), $stamp) ? true : throw PlatformAdminApiException::changedMeanwhile(what: $what, current: $current);
    }
}
