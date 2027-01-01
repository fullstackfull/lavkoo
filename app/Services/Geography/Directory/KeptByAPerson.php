<?php

namespace App\Services\Geography\Directory;

/** What a person decided about a place, which no import writes over. Kept in `geo_places.kept` as words between commas. */
final class KeptByAPerson
{
    public const NAME = 'name';

    public const PARENT = 'parent';

    public const LEVEL = 'level';

    public const STATUS = 'status';

    public const POINT = 'point';

    public const CHOICE = 'choice';

    /** @return list<string> */
    public static function read(?string $kept): array
    {
        return $kept === null || $kept === '' ? [] : explode(',', $kept);
    }

    public static function with(?string $kept, string ...$also): string
    {
        $all = array_unique([...self::read($kept), ...$also]);
        sort($all);

        return implode(',', $all);
    }

    public static function without(?string $kept, string ...$no): ?string
    {
        $left = array_diff(self::read($kept), $no);

        return $left === [] ? null : implode(',', $left);
    }
}
