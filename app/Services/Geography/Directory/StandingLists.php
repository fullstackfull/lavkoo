<?php

namespace App\Services\Geography\Directory;

use App\Enums\Geography\PlaceLevel;
use App\Enums\Geography\PlaceStatus;
use App\Models\AddressCity;
use App\Models\AddressRegion;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Leads the regions and cities that saved addresses and orders name to the places of the directory, and back. The old numbers are neither changed nor replaced.
 *
 * A link is made by itself only where one place answers to both names of the row, or where one place alone answers to either of them under the place of its region,
 * and its own name has no word more: "South Harbour" may also be called "Harbour" and is not it.
 * Where two rows lead to one place, or one row to two, nothing is written and a person decides. What a person decided is not looked at again.
 */
final class StandingLists
{
    public const REGION = 'region';

    public const CITY = 'city';

    private const BOTH_NAMES = 'both_names';

    private const ONE_NAME = 'one_name_in_its_region';

    private const A_PERSON = 'a_person';

    private const ROWS_AT_ONCE = 500;

    /** @return array{linked: int, unsure: int, stood: int} */
    public function link(string $country, bool $isWritten): array
    {
        $country = strtoupper($country);
        $regions = $this->linked(self::REGION);
        $rows = AddressRegion::query()->where('country_code', $country)->orderBy('id')->get(['id', 'name_ar', 'name_en']);
        $stood = $rows->whereIn('id', $regions->keys())->count();
        $found = $this->certain($country, $rows->whereNotIn('id', $regions->keys()), self::REGION, [PlaceLevel::First->value], static fn (): ?string => null);
        $regions = $regions->union(array_map(static fn (array $link): int => $link[0], $found));
        $this->write(self::REGION, $found, $isWritten);
        $report = ['linked' => count($found), 'unsure' => $rows->count() - $stood - count($found), 'stood' => $stood];

        $paths = DB::table('geo_places')->whereIn('id', $regions->values())->get(['id', 'path'])->mapWithKeys(static fn (object $place): array => [(int) $place->id => "{$place->path}{$place->id}/"]);
        $cities = $this->linked(self::CITY);
        $levels = array_values(array_diff(PlaceLevel::codes(), [PlaceLevel::Country->value, PlaceLevel::First->value, PlaceLevel::District->value, PlaceLevel::Block->value]));
        $all = collect();
        AddressCity::query()->whereIn('region_id', $rows->pluck('id'))->select(['id', 'region_id', 'name_ar', 'name_en'])
            ->chunkById(self::ROWS_AT_ONCE, function (Collection $part) use (&$all, &$report, $country, $cities, $levels, $regions, $paths): void {
                $open = $part->whereNotIn('id', $cities->keys());
                $report['stood'] += $part->count() - $open->count();
                $report['unsure'] += $open->count();
                $all = $all->union($this->candidates($country, $open, $levels, static fn (object $city): ?string => $paths->get($regions->get($city->region_id))));
            });
        $found = $this->onlyOnce($all->all(), self::CITY);
        $this->write(self::CITY, $found, $isWritten);

        return ['linked' => $report['linked'] + count($found), 'unsure' => $report['unsure'] - count($found), 'stood' => $report['stood']];
    }

    public function decide(string $kind, int $number, int $placeId, ?int $by): void
    {
        $country = match ($kind) {
            self::REGION => AddressRegion::query()->whereKey($number)->value('country_code'),
            self::CITY => AddressCity::query()->whereKey($number)->first()?->region?->country_code,
            default => null,
        };
        $isThere = $country !== null && DB::table('geo_places')->where('id', $placeId)->where('country_code', strtoupper($country))->where('status', '<>', PlaceStatus::Merged->value)->exists();
        if (!$isThere) {
            throw new InvalidArgumentException('There is no such row, or no such place in its country.');
        }
        DB::table('geo_legacy_places')->updateOrInsert(['kind' => $kind, 'legacy_id' => $number], ['place_id' => $placeId, 'found_by' => self::A_PERSON, 'decided_by' => $by, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** The place an old number leads to, and where that was merged, the one that stands for it. */
    public function placeOf(string $kind, int $number): ?int
    {
        $placeId = DB::table('geo_legacy_places')->where('kind', $kind)->where('legacy_id', $number)->value('place_id');
        $place = $placeId === null ? null : DB::table('geo_places')->where('id', $placeId)->first(['id', 'merged_into_id']);

        return $place === null ? null : (int) ($place->merged_into_id ?? $place->id);
    }

    /**
     * What an address writes in its old columns for a place: the city the place is or lies in, and its region.
     *
     * @return array{region_id: int|null, city_id: int|null}
     */
    public function numbersOf(string $country, int $placeId): array
    {
        $path = DB::table('geo_places')->where('id', $placeId)->where('country_code', strtoupper($country))->value('path');
        if ($path === null) {
            return ['region_id' => null, 'city_id' => null];
        }
        $way = array_reverse([...array_map(intval(...), array_filter(explode('/', $path), static fn (string $part): bool => $part !== '')), $placeId]);
        $links = DB::table('geo_legacy_places')->whereIn('place_id', $way)->get(['kind', 'legacy_id', 'place_id'])->groupBy('kind');
        $nearest = static function (string $kind) use ($links, $way): ?int {
            $ofTheKind = $links->get($kind, collect())->groupBy('place_id');
            foreach ($way as $one) {
                if ($ofTheKind->has($one)) {
                    // Two old rows a person led to one place: which of them is meant is not known.
                    return $ofTheKind[$one]->count() === 1 ? (int) $ofTheKind[$one][0]->legacy_id : null;
                }
            }

            return null;
        };
        $city = $nearest(self::CITY);

        return ['region_id' => $city === null ? $nearest(self::REGION) : (int) AddressCity::query()->whereKey($city)->value('region_id'), 'city_id' => $city];
    }

    /** @return Collection<int, int> old number => place */
    private function linked(string $kind): Collection
    {
        return DB::table('geo_legacy_places')->where('kind', $kind)->pluck('place_id', 'legacy_id')->map(static fn (mixed $id): int => (int) $id);
    }

    /**
     * @param list<string> $levels
     * @return array<int, array{int, string}>
     */
    private function certain(string $country, Collection $rows, string $kind, array $levels, callable $under): array
    {
        return $this->onlyOnce($this->candidates($country, $rows, $levels, $under, isAlone: true), $kind);
    }

    /**
     * @param list<string> $levels
     * @param callable(object): ?string $under the path of the region, or null where its place is not known
     * @return array<int, array{int, string}> old number => the one place, and how it was found
     */
    private function candidates(string $country, Collection $rows, array $levels, callable $under, bool $isAlone = false): array
    {
        $keys = $rows->flatMap(static fn (object $row): array => [PlaceText::key((string) $row->name_ar), PlaceText::key((string) $row->name_en)])->filter()->unique()->values()->all();
        $places = collect(array_chunk($keys, self::ROWS_AT_ONCE))->flatMap(static fn (array $part) => DB::table('geo_place_keys as k')->join('geo_places as p', 'p.id', '=', 'k.place_id')
            ->where('k.country_code', $country)->whereIn('k.search_key', $part)->where('k.is_whole', true)->whereIn('p.level', $levels)->where('p.status', PlaceStatus::Active->value)
            // A district around a town often has its name: the old list means the one a customer chooses.
            ->when($levels !== [PlaceLevel::First->value], static fn (Builder $query) => $query->where('p.is_selectable', true))
            ->get(['k.search_key', 'p.id', 'p.path', 'p.name']))->groupBy('search_key');

        $certain = [];
        foreach ($rows as $row) {
            $path = $under($row);
            $called = static fn (string $name): Collection => $places->get(PlaceText::key($name), collect())
                ->filter(static fn (object $place): bool => $path === null || str_starts_with($place->path, $path))->pluck('id')->unique();
            [$arabic, $english] = [$called((string) $row->name_ar), $called((string) $row->name_en)];
            $both = $arabic->intersect($english);
            $either = $arabic->merge($english)->unique();
            if ($both->count() === 1) {
                $certain[$row->id] = [(int) $both->first(), self::BOTH_NAMES];
            } elseif ($either->count() === 1 && ($path !== null || $isAlone)) {
                $place = $places->flatten(1)->firstWhere('id', $either->first());
                if ($isAlone || in_array(PlaceText::ownWords($place->name), [PlaceText::ownWords($row->name_ar), PlaceText::ownWords($row->name_en)], true)) {
                    $certain[$row->id] = [(int) $place->id, self::ONE_NAME];
                }
            }
        }

        return $certain;
    }

    /**
     * @param array<int, array{int, string}> $found
     * @return array<int, array{int, string}>
     */
    private function onlyOnce(array $found, string $kind): array
    {
        $taken = $this->linked($kind)->flip();
        $times = array_count_values(array_column($found, 0));

        return array_filter($found, static fn (array $link): bool => $times[$link[0]] === 1 && !$taken->has($link[0]));
    }

    /** @param array<int, array{int, string}> $found */
    private function write(string $kind, array $found, bool $isWritten): void
    {
        if (!$isWritten) {
            return;
        }
        $now = now();
        foreach (array_chunk($found, self::ROWS_AT_ONCE, true) as $part) {
            DB::table('geo_legacy_places')->insertOrIgnore(array_map(
                static fn (int $number, array $link): array => ['kind' => $kind, 'legacy_id' => $number, 'place_id' => $link[0], 'found_by' => $link[1], 'decided_by' => null, 'created_at' => $now, 'updated_at' => $now],
                array_keys($part),
                $part,
            ));
        }
    }
}
