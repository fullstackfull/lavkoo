<?php

namespace App\Services\Geography\Matching;

use App\Models\ProviderCity;
use App\Services\Fulfillment\Data\CityCandidate;
use App\Services\Geography\Data\Place;
use Illuminate\Support\Collection;

/**
 * Whether the parent a carrier gives a place is the parent it has with us. An approved link of the parent answers first; where there is none, the name of the
 * parent does, and only while one single place of ours is called so.
 */
final readonly class ParentsOfAList
{
    public const CONFIRMED = CityCandidate::REGION_CONFIRMED;

    /** The carrier names no parent: nothing confirms and nothing contradicts. */
    public const UNKNOWN = CityCandidate::REGION_UNKNOWN;

    /** It names one that is none of ours. */
    public const UNPLACEABLE = CityCandidate::REGION_UNPLACEABLE;

    public const CONTRADICTED = 'contradicted';

    public function __construct(private PlacesToLink $places)
    {
    }

    /**
     * @param Collection<int, Place> $places
     * @param array<int, iterable<ProviderCity>> $rows by the number of our place
     * @return array<int, array<string, string>> by our number, then by the id in the list
     */
    public function compare(CarrierPlacesList $list, string $country, Collection $places, array $rows): array
    {
        $all = collect($rows)->flatMap(static fn (iterable $some): array => is_array($some) ? array_values($some) : iterator_to_array($some, false));
        $linked = $this->linkedParents(list: $list, rows: $all);
        $byName = $this->parentsByName(country: $country, places: $places, rows: $all);

        $answers = [];
        foreach ($places as $id => $place) {
            $above = array_column($place->path, 'id');
            foreach ($rows[$id] ?? [] as $row) {
                $answers[$id][(string) $row->external_id] = $this->answer(place: $place, above: $above, linked: $linked[(string) $row->parent_ref] ?? null, row: $row, byName: $byName);
            }
        }

        return $answers;
    }

    /**
     * @param list<int> $above
     * @param array<string, list<int>> $byName
     */
    private function answer(Place $place, array $above, ?int $linked, ProviderCity $row, array $byName): string
    {
        if ($above === [] && $row->parent_ref === null && $row->region_external_id === null) {
            return self::CONFIRMED;
        }
        if ($linked !== null) {
            return in_array($linked, $above, true) ? self::CONFIRMED : self::CONTRADICTED;
        }

        $keys = PlaceNames::allWide([$row->region_name_ar, $row->region_name_en]);
        if ($keys === []) {
            return self::UNKNOWN;
        }

        $meant = array_values(array_unique(array_merge(...array_map(static fn (string $key): array => $byName[$key] ?? [], $keys))));
        if ($meant === []) {
            return self::UNPLACEABLE;
        }

        return match (true) {
            array_intersect($meant, $above) === [] => self::CONTRADICTED,
            count($meant) > 1 => self::UNPLACEABLE,
            default => self::CONFIRMED,
        };
    }

    /**
     * @param Collection<int, ProviderCity> $rows
     * @return array<string, int> our number, by the id the carrier gives the parent
     */
    private function linkedParents(CarrierPlacesList $list, Collection $rows): array
    {
        $refs = $rows->pluck('parent_ref')->filter(static fn ($ref): bool => $ref !== null && $ref !== '')->unique()->values();
        if ($refs->isEmpty()) {
            return [];
        }

        $level = (string) ($rows->first()->level ?? '');
        $parents = $list->places()->where('level', '<>', $level)->whereIn('external_ref', $refs->all())->get(['external_id', 'external_ref']);
        // The same number on two levels says nothing about which of them is the parent.
        $parents = $parents->groupBy('external_ref')->filter(static fn (Collection $same): bool => $same->count() === 1)->map(static fn (Collection $same): string => (string) $same->first()->external_id);
        $ours = $parents->isEmpty() ? collect() : $list->links()->approved()->whereIn('external_city_id', $parents->values()->all())->pluck('address_city_id', 'external_city_id');

        return $parents->map(static fn (string $externalId): ?int => $ours->has($externalId) ? (int) $ours[$externalId] : null)->filter()->all();
    }

    /**
     * @param Collection<int, Place> $places
     * @param Collection<int, ProviderCity> $rows
     * @return array<string, list<int>>
     */
    private function parentsByName(string $country, Collection $places, Collection $rows): array
    {
        $keys = PlaceNames::allWide($rows->flatMap(static fn (ProviderCity $row): array => [$row->region_name_ar, $row->region_name_en]));
        $levels = $places->flatMap(static fn (Place $place): array => array_column($place->path, 'level'))->unique();

        $byName = [];
        foreach ($keys === [] ? [] : $levels as $level) {
            foreach ($this->places->named(country: $country, level: $level, keys: $keys) as $parent) {
                foreach (PlaceNames::allWide($parent->names) as $key) {
                    $byName[$key][] = $parent->id;
                }
            }
        }

        return $byName;
    }
}
