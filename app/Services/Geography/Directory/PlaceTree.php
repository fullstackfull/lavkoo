<?php

namespace App\Services\Geography\Directory;

use App\Enums\Geography\PlaceStatus;
use Illuminate\Support\Facades\DB;

/** Keeps the way from a country down to each place true when one of them is put under another. */
final class PlaceTree
{
    /** Changes the beginning of the way of everything under a place. The place itself was written already. */
    public function carryAlong(int $placeId, string $country, string $from, string $to): int
    {
        if ($from === $to) {
            return 0;
        }

        $carried = 0;
        $last = 0;
        do {
            $rows = DB::table('geo_places')->where('country_code', $country)->where('path', 'like', "{$from}{$placeId}/%")->where('id', '>', $last)->orderBy('id')->limit(1000)->get(['id', 'path']);
            foreach ($rows->groupBy('path') as $path => $some) {
                DB::table('geo_places')->whereIn('id', $some->pluck('id')->all())->update(['path' => $to . substr((string) $path, strlen($from))]);
            }
            $carried += $rows->count();
            $last = (int) ($rows->last()->id ?? 0);
        } while ($rows->count() === 1000);

        return $carried;
    }

    public function noteChildren(int ...$parentIds): void
    {
        foreach (array_chunk(array_values(array_unique($parentIds)), 500) as $some) {
            $with = DB::table('geo_places')->whereIn('parent_id', $some)->where('status', PlaceStatus::Active->value)->distinct()->pluck('parent_id')->all();
            DB::table('geo_places')->whereIn('id', $with)->where('has_children', false)->update(['has_children' => true]);
            DB::table('geo_places')->whereIn('id', array_diff($some, $with))->where('has_children', true)->update(['has_children' => false]);
        }
    }
}
