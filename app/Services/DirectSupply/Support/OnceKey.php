<?php

namespace App\Services\DirectSupply\Support;

/** The key by which one happening is kept once, however often and from however many sides it is told. */
final class OnceKey
{
    public static function of(string|int|null ...$parts): string
    {
        return hash('sha256', implode('|', array_map(static fn (string|int|null $part): string => mb_strtolower(trim((string) $part)), $parts)));
    }
}
