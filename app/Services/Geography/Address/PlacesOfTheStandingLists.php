<?php

namespace App\Services\Geography\Address;

use App\Models\AddressCity;
use App\Models\AddressCityAlias;
use App\Models\AddressRegion;
use App\Services\Address\AddressSchema;
use App\Services\Address\AddressText;
use App\Services\Address\CityAliasNamespace;
use App\Services\Geography\Contracts\FindsPlaces;
use App\Services\Geography\Data\Place;
use App\Services\Geography\Data\PlacePage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The directory of places as the lists of regions and cities that stand already hold it. It answers until the part "Directory" binds its own.
 *
 * A region and a city may have the same number in those lists, so a region is numbered from {@see REGIONS_FROM} on; a city keeps its own number. These numbers
 * are for asking and are never stored: an address keeps `region_id` and `city_id`.
 */
class PlacesOfTheStandingLists implements FindsPlaces
{
    public const REGIONS_FROM = 1_000_000_000;

    public const LEVEL_REGION = 'region';

    public const LEVEL_CITY = 'city';

    private const MOST_AT_ONCE = 100;

    public function __construct(private readonly CityAliasNamespace $namespace)
    {
    }

    public function search(string $country, string $text, ?int $underId = null, array $levels = [], ?string $after = null, int $limit = 25): PlacePage
    {
        $keys = AddressText::searchKeys($text);
        if ($keys === []) {
            return $this->children(country: $country, parentId: $underId, after: $after, limit: $limit);
        }

        if (!AddressSchema::mastersReady()) {
            return new PlacePage(places: []);
        }

        if ($levels === [self::LEVEL_REGION]) {
            return $this->page(query: $this->likeAnyOf($this->regionsOf($country), $keys)->orderBy('sort_order')->orderBy('id'), after: $after, limit: $limit);
        }

        $regionId = $underId === null ? null : self::regionIdOf($underId);
        if ($underId !== null && $regionId === null) {
            return new PlacePage(places: []);
        }

        $aliases = $this->namespace->narrow(AddressCityAlias::query(), $this->namespace->of($country));
        $named = (clone $aliases)->where(static fn (Builder $query) => collect($keys)->each(static fn (string $key) => $query->orWhere('normalized_alias', 'like', '%' . $key . '%')))->select('city_id');
        $exact = (clone $aliases)->whereIn('normalized_alias', $keys)->pluck('city_id')->all();
        $loosest = end($keys);

        return $this->page(
            query: $this->citiesOf($country)
                ->when($regionId !== null, static fn (Builder $query) => $query->where('region_id', $regionId))
                ->where(fn (Builder $query) => $this->likeAnyOf($query, $keys)->orWhereIn('id', $named))
                ->orderByRaw(
                    'CASE WHEN normalized_ar = ? OR normalized_en = ?' . ($exact === [] ? '' : ' OR id IN (' . implode(',', array_fill(0, count($exact), '?')) . ')')
                    . ' THEN 0 WHEN normalized_ar LIKE ? OR normalized_en LIKE ? THEN 1 ELSE 2 END',
                    [$loosest, $loosest, ...$exact, $loosest . '%', $loosest . '%'],
                )
                ->orderByDesc('sort_order')->orderBy('name_en')->orderBy('id'),
            after: $after,
            limit: $limit,
        );
    }

    public function children(string $country, ?int $parentId = null, ?string $after = null, int $limit = 25): PlacePage
    {
        if (!AddressSchema::mastersReady()) {
            return new PlacePage(places: []);
        }

        if ($parentId === null) {
            return $this->page(query: $this->regionsOf($country)->orderBy('sort_order')->orderBy('id'), after: $after, limit: $limit);
        }

        $regionId = self::regionIdOf($parentId);

        return $regionId === null
            ? new PlacePage(places: [])
            : $this->page(query: $this->citiesOf($country)->where('region_id', $regionId)->orderByDesc('sort_order')->orderBy('name_en')->orderBy('id'), after: $after, limit: $limit);
    }

    public function find(string $country, int $placeId): ?Place
    {
        if (!AddressSchema::mastersReady()) {
            return null;
        }

        $regionId = self::regionIdOf($placeId);
        if ($regionId !== null) {
            $region = AddressRegion::query()->whereKey($regionId)->where('country_code', $country)->first();

            return $region === null ? null : $this->places(collect([$region]))[0];
        }

        $city = AddressCity::query()->whereKey($placeId)->whereHas('region', static fn (Builder $region) => $region->where('country_code', $country))->with('region')->first();

        return $city === null ? null : $this->places(collect([$city]))[0];
    }

    /** The number of a region of the standing lists that a place number stands for, or null where it is a city's. */
    public static function regionIdOf(int $placeId): ?int
    {
        return $placeId > self::REGIONS_FROM ? $placeId - self::REGIONS_FROM : null;
    }

    public static function placeIdOfRegion(int $regionId): int
    {
        return self::REGIONS_FROM + $regionId;
    }

    private function regionsOf(string $country): Builder
    {
        return AddressRegion::query()->active()->where('country_code', $country);
    }

    private function citiesOf(string $country): Builder
    {
        return AddressCity::query()->with('region')->active()->whereIn('region_id', $this->regionsOf($country)->select('id'));
    }

    /** @param list<string> $keys */
    private function likeAnyOf(Builder $query, array $keys): Builder
    {
        return $query->where(static function (Builder $either) use ($keys): void {
            foreach ($keys as $key) {
                $either->orWhere('normalized_ar', 'like', '%' . $key . '%')->orWhere('normalized_en', 'like', '%' . $key . '%');
            }
        });
    }

    private function page(Builder $query, ?string $after, int $limit): PlacePage
    {
        $limit = max(1, min($limit, self::MOST_AT_ONCE));
        $from = $after !== null && preg_match('/^\d{1,7}$/', $after) === 1 ? (int) $after : 0;
        $rows = $query->offset($from)->limit($limit + 1)->get();

        return new PlacePage(
            places: $this->places($rows->take($limit)),
            next: $rows->count() > $limit ? (string) ($from + $limit) : null,
        );
    }

    /**
     * @param Collection<int, AddressRegion>|Collection<int, AddressCity> $rows of one kind
     * @return list<Place>
     */
    private function places(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        if ($rows->first() instanceof AddressRegion) {
            $withCities = AddressCity::query()->active()->whereIn('region_id', $rows->pluck('id'))->distinct()->pluck('region_id')->flip();

            return $rows->map(static fn (AddressRegion $region): Place => new Place(
                id: self::placeIdOfRegion($region->id),
                country: strtoupper((string) $region->country_code),
                level: self::LEVEL_REGION,
                name: $region->name(),
                names: ['ar' => (string) $region->name_ar, 'en' => (string) $region->name_en],
                isSelectable: false,
                hasChildren: $withCities->has($region->id),
            ))->values()->all();
        }

        return $rows->map(static fn (AddressCity $city): Place => new Place(
            id: $city->id,
            country: strtoupper((string) $city->region->country_code),
            level: self::LEVEL_CITY,
            name: $city->name(),
            names: ['ar' => (string) $city->name_ar, 'en' => (string) $city->name_en],
            parentId: self::placeIdOfRegion($city->region_id),
            path: [['id' => self::placeIdOfRegion($city->region_id), 'level' => self::LEVEL_REGION, 'name' => $city->region->name()]],
            isSelectable: $city->is_active && $city->region->is_active,
        ))->values()->all();
    }
}
