<?php

namespace App\Services\Geography\Directory;

use Illuminate\Support\Facades\DB;

/**
 * Gives out the numbers of places. A number is given once and never again, whatever becomes of the place, so the row that counts is asked and not the
 * largest number that happens to be there. Taken in a transaction of its own where none is open, so an import that runs for minutes keeps nobody waiting.
 */
final class PlaceNumbers
{
    public const PLACES = 'places';

    public const POSTCODES = 'postcodes';

    /** Above every number of the standing lists, as the address form (regions from 1,000,000,000 on) writes them, so that one is never taken for the other; and below what an app keeps in 32 bits. */
    private const PLACES_FROM = 2_000_000_001;

    /** @return int the first of `$howMany` numbers that follow one another */
    public function take(string $of, int $howMany = 1): int
    {
        DB::table('geo_numbers')->insertOrIgnore(['name' => $of, 'next_number' => $of === self::PLACES ? self::PLACES_FROM : 1]);

        return DB::transaction(static function () use ($of, $howMany): int {
            $first = (int) DB::table('geo_numbers')->where('name', $of)->lockForUpdate()->value('next_number');
            DB::table('geo_numbers')->where('name', $of)->update(['next_number' => $first + max(1, $howMany)]);

            return $first;
        });
    }
}
