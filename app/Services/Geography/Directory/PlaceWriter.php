<?php

namespace App\Services\Geography\Directory;

use Illuminate\Support\Facades\DB;

/** Writes places with the names and the keys they are found by, many at once. It decides nothing: who may change what is settled before it is called. */
final class PlaceWriter
{
    /** SQLite takes the fewest bound values of the engines a shop runs on. */
    private const BOUND_VALUES = 30000;

    /** @param list<array<string, mixed>> $rows every row with the same columns */
    public function insert(string $table, array $rows, bool $skipWhatIsThere = false): void
    {
        if ($rows === []) {
            return;
        }

        foreach (array_chunk($rows, max(1, min(1000, intdiv(self::BOUND_VALUES, count($rows[0]))))) as $some) {
            $skipWhatIsThere ? DB::table($table)->insertOrIgnore($some) : DB::table($table)->insert($some);
        }
    }

    /** Works the keys of these places out again from what stands in the directory now. */
    public function rebuildKeys(int ...$placeIds): void
    {
        foreach (array_chunk($placeIds, 500) as $ids) {
            $names = DB::table('geo_place_names')->whereIn('place_id', $ids)->where('is_refused', false)->get(['place_id', 'name'])->groupBy('place_id');
            $lent = $this->namesOfWhatIsOfferedAs($ids);
            $rows = [];
            foreach (DB::table('geo_places')->whereIn('id', $ids)->get(['id', 'country_code', 'name', 'status', 'is_selectable', 'weight']) as $place) {
                $called = [$place->name, ...($names->get($place->id)?->pluck('name')->all() ?? []), ...($lent[(int) $place->id] ?? [])];
                array_push($rows, ...PlaceKeys::rows(
                    placeId: (int) $place->id,
                    country: $place->country_code,
                    status: $place->status,
                    isSelectable: (bool) $place->is_selectable,
                    weight: (int) $place->weight,
                    names: $called,
                ));
            }
            DB::table('geo_place_keys')->whereIn('place_id', $ids)->delete();
            $this->insert('geo_place_keys', $rows);
        }
    }

    /**
     * @param list<int> $divisionIds
     * @return array<int, list<string>> the names of the towns each of them is offered for
     */
    private function namesOfWhatIsOfferedAs(array $divisionIds): array
    {
        $towns = DB::table('geo_places')->whereIn('offered_as_id', $divisionIds)->get(['id', 'offered_as_id', 'name']);
        $names = DB::table('geo_place_names')->whereIn('place_id', $towns->pluck('id'))->where('is_refused', false)->get(['place_id', 'name'])->groupBy('place_id');
        $lent = [];
        foreach ($towns as $town) {
            $lent[(int) $town->offered_as_id] = [...($lent[(int) $town->offered_as_id] ?? []), $town->name, ...($names->get($town->id)?->pluck('name')->all() ?? [])];
        }

        return $lent;
    }
}
