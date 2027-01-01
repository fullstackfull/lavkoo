<?php

namespace App\Services\Geography;

use App\Models\AddressCity;
use App\Models\AddressRegion;
use App\Services\Address\AddressText;
use App\Services\Geography\Contracts\FindsPlaces;
use App\Services\Geography\Data\Place;
use App\Services\Geography\Data\PlacePage;
use App\Services\Geography\Matching\PlacesToLink;
use Illuminate\Database\Eloquent\Builder;

/**
 * Our side of a link: the regions and cities the shop has, by the very numbers the links, the saved addresses and the orders carry. The directory of the world
 * numbers its places apart (`geo_places`), so the centre of the links asks here and never whatever answers `FindsPlaces`.
 */
final readonly class PlacesOfTheAddressBook implements FindsPlaces
{
    public function __construct(private PlacesToLink $places)
    {
    }

    public function search(string $country, string $text, ?int $underId = null, array $levels = [], ?string $after = null, int $limit = 25): PlacePage
    {
        $keys = AddressText::searchKeys($text);
        if ($keys === [] || ($levels !== [] && !in_array(PlacesToLink::CITY, $levels, true))) {
            return new PlacePage(places: []);
        }

        return $this->page($this->cities($country, $underId)->where(static function (Builder $query) use ($keys): void {
            foreach ($keys as $key) {
                $query->orWhere('normalized_ar', 'like', $key . '%')->orWhere('normalized_en', 'like', $key . '%');
            }
        }), $after, $limit);
    }

    public function children(string $country, ?int $parentId = null, ?string $after = null, int $limit = 25): PlacePage
    {
        return match (true) {
            $parentId === null => $this->page(AddressRegion::query()->active()->where('country_code', $country), $after, $limit),
            PlacesToLink::regionOfNumber($parentId) !== null => $this->page($this->cities($country, $parentId), $after, $limit),
            default => new PlacePage(places: []),
        };
    }

    public function find(string $country, int $placeId): ?Place
    {
        return $this->places->of(country: $country, ids: [$placeId])->first();
    }

    /** @return Builder<AddressCity> */
    private function cities(string $country, ?int $underId): Builder
    {
        return AddressCity::query()->with('region')->active()
            ->whereHas('region', static fn (Builder $region) => $region->where('country_code', $country))
            ->when($underId !== null, static fn (Builder $query) => $query->where('region_id', PlacesToLink::regionOfNumber((int) $underId) ?? 0));
    }

    /** @param Builder<AddressCity>|Builder<AddressRegion> $rows */
    private function page(Builder $rows, ?string $after, int $limit): PlacePage
    {
        $found = $rows->when($after !== null, static fn (Builder $query) => $query->where('id', '>', (int) $after))->orderBy('id')->limit($limit + 1)->get();
        $page = $found->take($limit);

        return new PlacePage(places: $page->map(PlacesToLink::place(...))->values()->all(), next: $found->count() > $limit ? (string) $page->last()->id : null);
    }
}
