<?php

namespace App\Services\Geography\Directory;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Settles which places of a country a customer may stop at, after its template or its places changed. Where a division may be chosen, a town or a district of the
 * same name at the same spot is the same place to whoever looks for it, and is offered once: as the division, which is then also found by the names of the town. What a person decided of one place stays.
 */
final class SelectablePlaces
{
    private const SAME_SPOT_KM = 8.0;

    public function __construct(private readonly ChosenLevels $chosen, private readonly PlaceWriter $writer)
    {
    }

    /** @return int how many places changed */
    public function settle(string $country): int
    {
        $levels = $this->chosen->of($country);
        $open = static fn (): Builder => DB::table('geo_places')->where('country_code', $country)
            ->where(static fn (Builder $either) => $either->whereNull('kept')->orWhere('kept', 'not like', '%' . KeptByAPerson::CHOICE . '%'));
        $standIns = $this->chosen->hasDivisions($country) ? $this->standIns($country, $levels) : [];
        $decided = $standIns === [] ? [] : DB::table('geo_places')->where('country_code', $country)->where('kept', 'like', '%' . KeptByAPerson::CHOICE . '%')->pluck('id')->all();
        $standIns = array_diff_key($standIns, array_flip($decided));

        $on = array_values(array_diff($open()->whereIn('level', $levels)->where('is_selectable', false)->pluck('id')->all(), array_keys($standIns)));
        $off = $open()->whereNotIn('level', $levels)->where('is_selectable', true)->pluck('id')->all();
        foreach (array_chunk(array_keys($standIns), 1000) as $some) {
            array_push($off, ...$open()->whereIn('id', $some)->where('is_selectable', true)->pluck('id')->all());
        }
        $before = DB::table('geo_places')->where('country_code', $country)->whereNotNull('offered_as_id')->pluck('offered_as_id', 'id')->all();
        $this->noteStandIns($standIns, $before);
        foreach ([[$on, true], [$off, false]] as [$ids, $isSelectable]) {
            foreach (array_chunk($ids, 1000) as $some) {
                DB::table('geo_places')->whereIn('id', $some)->update(['is_selectable' => $isSelectable]);
                $this->writer->rebuildKeys(...$some);
            }
        }
        $this->writer->rebuildKeys(...array_unique(array_map(intval(...), [...array_values($standIns), ...array_values($before)])));

        return count($on) + count($off);
    }

    /**
     * @param array<int, int> $standIns
     * @param array<int, int|string> $before
     */
    private function noteStandIns(array $standIns, array $before): void
    {
        foreach (array_chunk(array_keys(array_diff_key($before, $standIns)), 1000) as $some) {
            DB::table('geo_places')->whereIn('id', $some)->update(['offered_as_id' => null]);
        }
        foreach ($standIns as $placeId => $divisionId) {
            if ((int) ($before[$placeId] ?? 0) !== $divisionId) {
                DB::table('geo_places')->where('id', $placeId)->update(['offered_as_id' => $divisionId]);
            }
        }
    }

    /**
     * @param list<string> $levels
     * @return array<int, int> a town or a district => the nearest division that is offered for it
     */
    private function standIns(string $country, array $levels): array
    {
        $livedIn = array_values(array_filter($levels, ChosenLevels::isLivedIn(...)));
        $pairs = DB::table('geo_places as d')->join('geo_place_keys as dk', 'dk.place_id', '=', 'd.id')
            ->join('geo_place_keys as tk', static fn ($join) => $join->on('tk.search_key', '=', 'dk.search_key')->where('tk.country_code', $country)->where('tk.is_whole', true))
            ->join('geo_places as t', 't.id', '=', 'tk.place_id')
            ->where('d.country_code', $country)->whereIn('d.level', array_values(array_diff($levels, $livedIn)))->where('d.status', 'active')->where('dk.is_whole', true)
            ->whereIn('t.level', $livedIn)->where('t.status', 'active')->whereNotNull('d.latitude')->whereNotNull('t.latitude')
            ->distinct()->get(['t.id', 'd.id as division', 't.latitude as tlat', 't.longitude as tlon', 'd.latitude as dlat', 'd.longitude as dlon']);

        $nearest = [];
        foreach ($pairs as $pair) {
            $far = self::kilometres($pair->tlat, $pair->tlon, $pair->dlat, $pair->dlon);
            if ($far <= self::SAME_SPOT_KM && $far < ($nearest[$pair->id][0] ?? INF)) {
                $nearest[$pair->id] = [$far, (int) $pair->division];
            }
        }

        return array_map(static fn (array $one): int => $one[1], $nearest);
    }

    public static function kilometres(float $lat, float $lon, float $otherLat, float $otherLon): float
    {
        $half = sin(deg2rad($otherLat - $lat) / 2) ** 2 + cos(deg2rad($lat)) * cos(deg2rad($otherLat)) * sin(deg2rad($otherLon - $lon) / 2) ** 2;

        return 12742 * asin(min(1.0, sqrt($half)));
    }
}
