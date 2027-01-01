<?php

namespace App\Services\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Services\Address\AddressCountry;
use App\Services\Geography\Contracts\FindsPlaces;
use App\Services\Geography\Data\Place;
use Illuminate\Validation\ValidationException;

/** The one place that says how a place of the directory and the `region_id` and `city_id` of an address answer each other. */
class PlaceOfAnAddress
{
    public function __construct(private readonly FindsPlaces $places)
    {
    }

    /** @return array{region_id: int|null, city_id: int|null} */
    public function columnsOf(Place $place): array
    {
        $ids = [...array_column($place->path, 'id', 'level'), $place->level => $place->id];
        $region = $ids[PlacesOfTheStandingLists::LEVEL_REGION] ?? null;

        return [
            'region_id' => $region === null ? null : PlacesOfTheStandingLists::regionIdOf($region),
            'city_id' => $ids[PlacesOfTheStandingLists::LEVEL_CITY] ?? null,
        ];
    }

    /** The number of the deepest place an address names, for the form that opens it again. */
    public function idOf(mixed $regionId, mixed $cityId): ?int
    {
        return match (true) {
            (int) $cityId > 0 => (int) $cityId,
            (int) $regionId > 0 => PlacesOfTheStandingLists::placeIdOfRegion((int) $regionId),
            default => null,
        };
    }

    /** @return array{place_id?: int|null} what a saved address tells a form beside its own columns, and nothing while the form is off */
    public function ofASavedAddress(mixed $address): array
    {
        return AddressAbilities::isOn(AddressAbility::PlacesForm)
            ? ['place_id' => $this->idOf(regionId: data_get($address, 'region_id'), cityId: data_get($address, 'city_id'))]
            : [];
    }

    /**
     * What a client sent, with the region and city of the place it named by one number. A place of another country is refused and never dropped in silence.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function read(array $input, mixed $country): array
    {
        $placeId = $input['place_id'] ?? null;
        unset($input['place_id']);

        if ($placeId === null || $placeId === '' || !AddressAbilities::isOn(AddressAbility::PlacesForm)) {
            return $input;
        }

        $code = AddressCountry::anyCountryIsoCode(is_scalar($country) ? (string) $country : null);
        $place = $code === null || filter_var($placeId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
            ? null
            : $this->places->find(country: $code, placeId: (int) $placeId);

        if ($place === null) {
            throw ValidationException::withMessages(['city_id' => [translate('address_place_of_another_country')]]);
        }

        return [...$input, ...$this->columnsOf($place)];
    }
}
