<?php

namespace App\Services\Geography\Matching;

use App\Enums\Fulfillment\MappingStatus;
use App\Models\CarrierPlaceScope;
use App\Models\ProviderCityMapping;
use App\Services\Geography\Data\Place;
use Illuminate\Support\Collection;

/** Which places of a carrier could be meant by a place of ours, the better reasons first. It proposes and links nothing. */
final readonly class PlaceSuggestions
{
    public function __construct(private PlacesToLink $places, private ParentsOfAList $parents)
    {
    }

    /** @return list<PlaceSuggestion> */
    public function for(CarrierPlaceScope $scope, Place $place): array
    {
        return $this->forMany(scope: $scope, places: collect([$place->id => $place]))[$place->id];
    }

    /**
     * @param Collection<int, Place> $places of one level
     * @return array<int, list<PlaceSuggestion>> by our number; every place has an entry
     */
    public function forMany(CarrierPlaceScope $scope, Collection $places): array
    {
        if ($places->isEmpty()) {
            return [];
        }

        $list = CarrierPlacesList::ofScope($scope);
        $ids = $places->keys()->all();
        $names = $this->places->otherNames(country: $scope->country, ids: $ids, scopeId: $scope->id);
        $keysOf = static fn (Place $place): array => PlaceNames::allWide([...array_values($place->names), ...$names[$place->id] ?? []]);
        $named = $list->named(keys: $places->flatMap($keysOf)->all(), level: $places->first()->level);

        $rows = [];
        foreach ($places as $id => $place) {
            $rows[$id] = [];
            foreach ($keysOf($place) as $key) {
                $rows[$id] += $named[$key] ?? [];
            }
        }
        $agrees = $this->parents->compare(list: $list, country: $scope->country, places: $places, rows: $rows);
        $refused = $list->links()->whereIn('address_city_id', $ids)->whereIn('status', [MappingStatus::Rejected->value, MappingStatus::Retired->value])->get(['address_city_id', 'external_city_id'])
            ->map(static fn (ProviderCityMapping $link): string => $link->address_city_id . '|' . $link->external_city_id)->flip();
        $found = array_values(array_unique(array_merge(...array_map(static fn (array $some): array => array_map(strval(...), array_keys($some)), array_values($rows)))));
        $taken = $found === [] ? collect() : $list->links()->approved()->whereIn('external_city_id', $found)->get(['address_city_id', 'external_city_id'])->groupBy('external_city_id');

        $suggestions = [];
        foreach ($places as $id => $place) {
            $exact = PlaceNames::allExact([...array_values($place->names), ...$names[$id] ?? []]);
            $suggestions[$id] = [];
            foreach ($rows[$id] as $externalId => $row) {
                $suggestions[$id][] = new PlaceSuggestion(
                    row: $row,
                    parent: $agrees[$id][(string) $externalId] ?? ParentsOfAList::UNKNOWN,
                    isWrittenTheSame: array_intersect($exact, PlaceNames::allExact([$row->name_ar, $row->name_en, ...array_values((array) $row->names)])) !== [],
                    wasRefused: $refused->has($id . '|' . $externalId),
                    takenBy: collect($taken->get($externalId, []))->pluck('address_city_id')->map(intval(...))->reject(static fn (int $ours): bool => $ours === $id)->values()->all(),
                );
            }
            usort($suggestions[$id], static fn (PlaceSuggestion $a, PlaceSuggestion $b): int => $a->rank() <=> $b->rank());
        }

        return $suggestions;
    }
}
