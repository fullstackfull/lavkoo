<?php

namespace App\Services\Geography\Directory;

use App\Enums\Geography\PlaceStatus;
use App\Services\Geography\Contracts\FindsPlaces;
use App\Services\Geography\Data\Place;
use App\Services\Geography\Data\PlacePage;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Reads the directory for a customer's form, a carrier's links and the panel. Every page is found over an index, and the next one starts where it ended. */
final class PlaceFinder implements FindsPlaces
{
    public const MAX_LIMIT = 100;

    /** The last letter there is: what begins with a key lies between the key and the key with this after it. */
    private const LAST_LETTER = "\u{10FFFF}";

    public function __construct(private readonly PlaceReader $reader)
    {
    }

    public function search(string $country, string $text, ?int $underId = null, array $levels = [], ?string $after = null, int $limit = 25): PlacePage
    {
        $country = strtoupper($country);
        $asked = PlaceText::asked($text);
        $under = null;
        if ($underId !== null) {
            $under = DB::table('geo_places')->where('id', $underId)->where('country_code', $country)->value('path');
            if ($under === null) {
                return new PlacePage(places: [], release: $this->reader->release($country));
            }
            $under .= $underId . '/';
        }

        $query = $asked === []
            ? $this->largest(country: $country, under: $under, levels: $levels)
            : $this->called(country: $country, asked: $asked, under: $under, levels: $levels);

        return $this->page(query: $query, country: $country, after: $after, limit: $limit);
    }

    public function children(string $country, ?int $parentId = null, ?string $after = null, int $limit = 25): PlacePage
    {
        $country = strtoupper($country);
        $parentId ??= $this->reader->placeOfTheCountry($country);
        if ($parentId === null) {
            return new PlacePage(places: [], release: null);
        }

        $query = DB::table('geo_places as p')->where('p.parent_id', $parentId)->where('p.country_code', $country)->where('p.status', PlaceStatus::Active->value)
            ->selectRaw('p.id as place_id, 0 as distance, p.weight as weight');

        return $this->page(query: $query, country: $country, after: $after, limit: $limit);
    }

    public function find(string $country, int $placeId): ?Place
    {
        return $this->reader->places([$placeId], strtoupper($country))[0] ?? null;
    }

    /**
     * @param list<string> $asked
     * @param list<string> $levels
     */
    private function called(string $country, array $asked, ?string $under, array $levels): Builder
    {
        $query = DB::table('geo_place_keys as k')->where('k.country_code', $country)
            ->where('k.offered', '>=', $levels === [] ? PlaceKeys::CHOSEN : PlaceKeys::WALKED_THROUGH)
            ->where(static function (Builder $either) use ($asked): void {
                foreach ($asked as $key) {
                    $either->orWhereBetween('k.search_key', [$key, $key . self::LAST_LETTER]);
                }
            });
        if ($under !== null || $levels !== []) {
            $query->join('geo_places as p', 'p.id', '=', 'k.place_id');
            $this->narrow(query: $query, under: $under, levels: $levels);
        }

        $same = implode(',', array_fill(0, count($asked), '?'));

        return $query->groupBy('k.place_id')->selectRaw(
            "k.place_id as place_id, min(case when k.search_key in ({$same}) then 1 - k.is_whole else 3 - k.is_whole end) as distance, max(k.weight) as weight",
            $asked,
        );
    }

    /** @param list<string> $levels */
    private function largest(string $country, ?string $under, array $levels): Builder
    {
        $query = DB::table('geo_places as p')->where('p.country_code', $country)->where('p.status', PlaceStatus::Active->value);
        if ($levels === []) {
            $query->where('p.is_selectable', true);
        }
        $this->narrow(query: $query, under: $under, levels: $levels);

        return $query->selectRaw('p.id as place_id, 0 as distance, p.weight as weight');
    }

    /** @param list<string> $levels */
    private function narrow(Builder $query, ?string $under, array $levels): void
    {
        if ($under !== null) {
            $query->where('p.path', 'like', $under . '%');
        }
        if ($levels !== []) {
            $query->whereIn('p.level', $levels);
        }
    }

    private function page(Builder $query, string $country, ?string $after, int $limit): PlacePage
    {
        $limit = max(1, min($limit, self::MAX_LIMIT));
        $rows = DB::query()->fromSub($query, 'found')
            ->when($this->mark($after), static function (Builder $found, array $mark): void {
                [$distance, $weight, $id] = $mark;
                $found->where(static fn (Builder $later) => $later->where('distance', '>', $distance)
                    ->orWhere(static fn (Builder $same) => $same->where('distance', $distance)->where('weight', '<', $weight))
                    ->orWhere(static fn (Builder $same) => $same->where('distance', $distance)->where('weight', $weight)->where('place_id', '<', $id)));
            })
            ->orderBy('distance')->orderByDesc('weight')->orderByDesc('place_id')
            ->limit($limit + 1)->get();

        $last = $rows->count() > $limit ? $rows->slice(0, $limit)->last() : null;

        return new PlacePage(
            places: $this->reader->places($rows->take($limit)->map(static fn (object $row): int => (int) $row->place_id)->all(), $country),
            next: $last === null ? null : rtrim(strtr(base64_encode("{$last->distance}.{$last->weight}.{$last->place_id}"), '+/', '-_'), '='),
            release: $this->reader->release($country),
        );
    }

    /** @return array{0: int, 1: int, 2: int}|null null for the first page and for a mark nobody gave out */
    private function mark(?string $after): ?array
    {
        $text = $after === null ? false : base64_decode(strtr($after, '-_', '+/'), true);

        return $text !== false && preg_match('/^(\d)\.(\d{1,3})\.(\d{1,19})$/', $text, $parts) === 1
            ? [(int) $parts[1], (int) $parts[2], (int) $parts[3]]
            : null;
    }
}
