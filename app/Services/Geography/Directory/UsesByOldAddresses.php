<?php

namespace App\Services\Geography\Directory;

use App\Services\Geography\Contracts\TellsWhereAPlaceIsUsed;
use Illuminate\Support\Facades\DB;

/** The regions and cities of the older lists that were led to a place. */
final class UsesByOldAddresses implements TellsWhereAPlaceIsUsed
{
    public function what(): string
    {
        return 'regions_and_cities_of_the_older_list';
    }

    public function count(array $placeIds): array
    {
        return DB::table('geo_legacy_places')->whereIn('place_id', $placeIds)->groupBy('place_id')->selectRaw('place_id, count(*) as many')->pluck('many', 'place_id')->map(static fn (mixed $number): int => (int) $number)->all();
    }
}
