<?php

namespace App\Services\Geography\Directory;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Settles which places of a country a customer may stop at, after its template or its places changed. Where a division may be chosen, a town or a district of the
 * same name at the same spot is the same place to whoever looks for it, and is offered once: as the division. What a person decided of one place stays.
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
        $twins = $this->chosen->hasDivisions($country) ? $this->twins($country, $levels) : [];
        $open = static fn (): Builder => DB::table('geo_places')->where('country_code', $country)
            ->where(static fn (Builder $either) => $either->whereNull('kept')->orWhere('kept', 'not like', '%' . KeptByAPerson::CHOICE . '%'));

        $on = array_values(array_diff($open()->whereIn('level', $levels)->where('is_selectable', false)->pluck('id')->all(), $twins));
        $off = $open()->whereNotIn('level', $levels)->where('is_selectable', true)->pluck('id')->all();
        foreach (array_chunk($twins, 1000) as $some) {
            array_push($off, ...$open()->whereIn('id', $some)->where('is_selectable', true)->pluck('id')->all());
        }
        foreach ([[$on, true], [$off, false]] as [$ids, $isSelectable]) {
            foreach (array_chunk($ids, 1000) as $some) {
                DB::table('geo_places')->whereIn('id', $some)->update(['is_selectable' => $isSelectable]);
                $this->writer->rebuildKeys(...$some);
            }
        }

        return count($on) + count($off);
    }

    /**
     * @param list<string> $levels
     * @return list<int>
     */
    private function twins(string $country, array $levels): array
    {
        $livedIn = array_values(array_filter($levels, ChosenLevels::isLivedIn(...)));
        $pairs = DB::table('geo_places as d')->join('geo_place_keys as dk', 'dk.place_id', '=', 'd.id')
            ->join('geo_place_keys as tk', static fn ($join) => $join->on('tk.search_key', '=', 'dk.search_key')->where('tk.country_code', $country)->where('tk.is_whole', true))
            ->join('geo_places as t', 't.id', '=', 'tk.place_id')
            ->where('d.country_code', $country)->whereIn('d.level', array_values(array_diff($levels, $livedIn)))->where('d.status', 'active')->where('dk.is_whole', true)
            ->whereIn('t.level', $livedIn)->whereNotNull('d.latitude')->whereNotNull('t.latitude')
            ->distinct()->get(['t.id', 't.latitude as tlat', 't.longitude as tlon', 'd.latitude as dlat', 'd.longitude as dlon']);

        return $pairs->filter(static fn (object $pair): bool => self::kilometres($pair->tlat, $pair->tlon, $pair->dlat, $pair->dlon) <= self::SAME_SPOT_KM)->pluck('id')->unique()->map(static fn (mixed $id): int => (int) $id)->values()->all();
    }

    public static function kilometres(float $lat, float $lon, float $otherLat, float $otherLon): float
    {
        $half = sin(deg2rad($otherLat - $lat) / 2) ** 2 + cos(deg2rad($lat)) * cos(deg2rad($otherLat)) * sin(deg2rad($otherLon - $lon) / 2) ** 2;

        return 12742 * asin(min(1.0, sqrt($half)));
    }
}
