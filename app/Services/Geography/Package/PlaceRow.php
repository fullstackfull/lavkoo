<?php

namespace App\Services\Geography\Package;

/**
 * One line of a package: a place as a source describes it, under short keys because there are millions of them.
 *
 * `r` its number there, `u` the number of its parent, `l` level, `k` the source's own word for its kind, `n` name as written there, `y`/`x` latitude and
 * longitude, `p` population, `w` weight, `s` `active` or `historic`, `c` whether others lie under it, `t` names as [language, name, kind, preferred, from, to],
 * `i` numbers of other sources as [what, number], `z` postcodes, `m` our own number where the row speaks of a place the directory has, `a` where it does nothing
 * but say which place others lie under. What is empty is left out. A parent always comes before what lies under it.
 */
final class PlaceRow
{
    public const MAX_NAME = 200;

    public const MAX_REF = 64;

    /** @param array<string, mixed> $row */
    public static function line(array $row): string
    {
        return json_encode(
            array_filter($row, static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== [] && $value !== false),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );
    }

    /** What tells whether a source says something else about a place than the last time. */
    public static function fingerprint(string $line): string
    {
        return hash('xxh3', $line);
    }
}
