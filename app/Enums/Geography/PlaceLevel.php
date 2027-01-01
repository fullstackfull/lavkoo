<?php

namespace App\Enums\Geography;

/**
 * Where a place stands in the tree of its country. What a country calls a level, and whether it has one at all, is in its template: a country without a
 * second division has no rows of it, and none is made up for it.
 */
enum PlaceLevel: string
{
    case Country = 'country';
    case First = 'admin1';
    case Second = 'admin2';
    case Third = 'admin3';
    case Fourth = 'admin4';
    case Fifth = 'admin5';
    case Area = 'area';
    case Locality = 'locality';
    case District = 'district';
    case Block = 'block';

    /** A customer may live in it by name. A division is walked through on the way, and is chosen only where the template of the country says so. */
    public function isLivedIn(): bool
    {
        return in_array($this, [self::Locality, self::District, self::Block], true);
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_column(self::cases(), 'value');
    }
}
