<?php

namespace App\Services\Geography\Matching;

use App\Models\AddressCity;
use App\Models\AddressCityAlias;
use App\Models\AddressRegion;
use App\Models\CarrierPlaceName;
use App\Services\Address\CityAliasNamespace;
use App\Services\Geography\Data\Place;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Our places as the linking needs them: a country's places of one level in parts, and the ones a name could mean. It stands on `address_regions` and
 * `address_cities` until the directory of the world has its tables; a region is numbered apart from the cities, since one number here means one place.
 */
final readonly class PlacesToLink
{
    public const REGION = 'region';

    public const CITY = 'city';

    /** The numbers of the regions begin here, far above any city's. */
    private const REGIONS_FROM = 1_000_000_000_000;

    private const PART = 200;

    public function __construct(private CityAliasNamespace $aliases)
    {
    }

    public static function numberOfRegion(int $regionId): int
    {
        return self::REGIONS_FROM + $regionId;
    }

    public static function regionOfNumber(int $placeId): ?int
    {
        return $placeId > self::REGIONS_FROM ? $placeId - self::REGIONS_FROM : null;
    }

    /** @return iterable<Collection<int, Place>> by our number */
    public function inParts(string $country, string $level): iterable
    {
        $lastId = 0;
        do {
            $part = $this->rows(country: $country, level: $level)?->where('id', '>', $lastId)->orderBy('id')->limit(self::PART)->get() ?? collect();
            if ($part->isNotEmpty()) {
                $lastId = (int) $part->last()->id;
                yield $this->asPlaces($part);
            }
        } while ($part->count() === self::PART);
    }

    /**
     * @param list<int> $ids
     * @return Collection<int, Place>
     */
    public function of(string $country, array $ids): Collection
    {
        $regions = array_filter(array_map(self::regionOfNumber(...), $ids));
        $cities = array_filter($ids, static fn (int $id): bool => self::regionOfNumber($id) === null);

        return collect([self::REGION => $regions, self::CITY => $cities])
            ->flatMap(fn (array $wanted, string $level): array => $wanted === [] ? [] : $this->asPlaces($this->rows(country: $country, level: $level, active: false)->whereIn('id', $wanted)->get())->all())
            ->keyBy('id');
    }

    /**
     * Every active place of the country and level one of these keys could mean.
     *
     * @param list<string> $keys what PlaceNames::wide() makes of a name
     * @return Collection<int, Place>
     */
    public function named(string $country, string $level, array $keys): Collection
    {
        $found = collect();
        foreach (array_chunk($keys, self::PART) as $part) {
            $rows = $this->rows(country: $country, level: $level)?->where(static fn (Builder $query) => $query->whereIn('normalized_ar', $part)->orWhereIn('normalized_en', $part))->get() ?? collect();
            $found = $found->union($this->asPlaces($rows));
        }

        return $found;
    }

    /**
     * The other names somebody approved for these places: ours, and the ones that count in this scope alone.
     *
     * @param list<int> $ids
     * @return array<int, list<string>>
     */
    public function otherNames(string $country, array $ids, ?int $scopeId = null): array
    {
        $cities = array_filter($ids, static fn (int $id): bool => self::regionOfNumber($id) === null);
        $ours = $cities === [] ? collect() : $this->aliases->narrow(AddressCityAlias::query(), $this->aliases->of($country))->whereIn('city_id', $cities)->get(['city_id', 'alias']);
        $theirs = $scopeId === null ? collect() : CarrierPlaceName::query()->where('scope_id', $scopeId)->whereIn('place_id', $ids)->get(['place_id', 'name']);

        $names = [];
        foreach ($ours as $alias) {
            $names[(int) $alias->city_id][] = (string) $alias->alias;
        }
        foreach ($theirs as $name) {
            $names[$name->place_id][] = (string) $name->name;
        }

        return $names;
    }

    /** @return Builder<AddressCity>|Builder<AddressRegion>|null null for a level we have no places of */
    private function rows(string $country, string $level, bool $active = true): ?Builder
    {
        return match ($level) {
            self::REGION => AddressRegion::query()->where('country_code', $country)->when($active, static fn (Builder $query) => $query->where('is_active', true)),
            self::CITY => AddressCity::query()->with('region')->whereHas('region', static fn (Builder $region) => $region->where('country_code', $country))
                ->when($active, static fn (Builder $query) => $query->where('is_active', true)),
            default => null,
        };
    }

    /**
     * @param Collection<int, AddressCity>|Collection<int, AddressRegion> $rows
     * @return Collection<int, Place>
     */
    private function asPlaces(Collection $rows): Collection
    {
        return $rows->map(static fn (AddressCity|AddressRegion $row): Place => self::place($row))->keyBy('id');
    }

    public static function place(AddressCity|AddressRegion $row): Place
    {
        $names = array_filter(['ar' => (string) $row->name_ar, 'en' => (string) $row->name_en]);
        if ($row instanceof AddressRegion) {
            return new Place(id: self::numberOfRegion((int) $row->id), country: (string) $row->country_code, level: self::REGION, name: $row->name(), names: $names, isSelectable: false, hasChildren: true);
        }

        $region = $row->region;
        $parentId = $region === null ? null : self::numberOfRegion((int) $region->id);

        return new Place(
            id: (int) $row->id,
            country: (string) $region?->country_code,
            level: self::CITY,
            name: $row->name(),
            names: $names,
            parentId: $parentId,
            path: $region === null ? [] : [['id' => $parentId, 'level' => self::REGION, 'name' => $region->name()]],
            isSelectable: (bool) $row->is_active,
        );
    }
}
