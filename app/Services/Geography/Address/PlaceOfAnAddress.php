<?php

namespace App\Services\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Services\Address\AddressCountry;
use App\Services\Geography\Data\Place;
use Illuminate\Validation\ValidationException;

/** The one place that says how a place of the directory and the `region_id` and `city_id` of an address answer each other. */
class PlaceOfAnAddress
{
    public function __construct(private readonly PlacesOfAnAddressForm $places)
    {
    }

    /** @return array{region_id: int|null, city_id: int|null} */
    public function columnsOf(Place $place): array
    {
        $ids = [...array_column($place->path, 'id', 'level'), $place->level => $place->id];
        $region = $ids[PlacesOfTheStandingLists::LEVEL_REGION] ?? null;

        return [
            'region_id' => $region === null || PlacesOfAnAddressForm::directoryIdOf($region) !== null ? $region : PlacesOfTheStandingLists::regionIdOf($region),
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

    /**
     * What a saved address tells a form over its own columns, and nothing while the form is off. A place of the directory is told with the numbers a form has
     * for it, so that the form opens with it and sends the same back.
     *
     * @return array{place_id?: int|null, region_id?: int|null, city_id?: int|null}
     */
    public function ofASavedAddress(mixed $address): array
    {
        $directoryId = (int) data_get($address, 'geo_place_id');
        $country = AddressCountry::anyCountryIsoCode(is_string($written = data_get($address, 'country')) ? $written : null);
        $place = $directoryId < 1 || $country === null || !AddressAbilities::isOn(AddressAbility::PlacesForm)
            ? null
            : $this->places->find(country: $country, placeId: PlacesOfAnAddressForm::placeIdOfTheDirectory($directoryId));
        if ($place !== null) {
            return ['place_id' => $place->id] + $this->columnsOf($place);
        }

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

    /**
     * The place of the directory that was named with the numbers a form sends, or null where none of them is of the directory.
     *
     * @param array<string, mixed> $input
     * @param int|null $held the place of the directory the address has already, which it may keep after it was put away
     * @throws ValidationException where it is of another country, is offered no more, or does not lie in the division named with it
     */
    public function ofTheDirectory(array $input, ?string $country, ?int $held = null): ?Place
    {
        $named = static fn (string $field): ?int => is_numeric($input[$field] ?? null) ? PlacesOfAnAddressForm::directoryIdOf((int) $input[$field]) : null;
        $division = $named('region_id');
        $directoryId = $named('city_id') ?? $division;
        if ($directoryId === null) {
            return null;
        }

        $place = $country === null ? null : $this->places->find(country: $country, placeId: PlacesOfAnAddressForm::placeIdOfTheDirectory($directoryId));
        $isOffered = $place !== null && ($directoryId === $held || ($place->status === 'active' && $this->places->formOfTheDirectory($country) !== null));
        $liesInIt = $place !== null && ($division === null || $division === $directoryId
            || in_array(PlacesOfAnAddressForm::placeIdOfTheDirectory($division), array_column($place->path, 'id'), true));
        if (!$isOffered || !$liesInIt) {
            throw ValidationException::withMessages(['city_id' => [translate('address_place_of_another_country')]]);
        }

        return $place;
    }
}
