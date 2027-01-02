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

    /** @return array{region_id: int|null, city_id: int|null} numbers of the lists that stand, and none for a place of the directory: that one is told by its own number alone */
    public function columnsOf(Place $place): array
    {
        if (PlacesOfAnAddressForm::directoryIdOf($place->id) !== null) {
            return ['region_id' => null, 'city_id' => null];
        }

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

    /**
     * What a saved address tells a form over its own columns, and nothing while the form is off: the number the form opens with and sends back.
     *
     * @return array{place_id?: int|null, region_id?: int|null, city_id?: int|null}
     */
    public function ofASavedAddress(mixed $address): array
    {
        $directoryId = (int) data_get($address, 'geo_place_id');
        $country = AddressCountry::anyCountryIsoCode(is_string($written = data_get($address, 'country')) ? $written : null);
        $place = $directoryId < 1 || $country === null || !AddressAbilities::isOn(AddressAbility::PlacesForm)
            ? null
            : $this->places->find(country: $country, placeId: $directoryId);
        if ($place !== null) {
            return ['place_id' => $place->id] + $this->columnsOf($place);
        }

        return AddressAbilities::isOn(AddressAbility::PlacesForm)
            ? ['place_id' => $this->idOf(regionId: data_get($address, 'region_id'), cityId: data_get($address, 'city_id'))]
            : [];
    }

    /**
     * What a client sent, with the region and city of the place it named by one number. A place of the directory has neither and keeps its number. A place of
     * another country is refused and never dropped in silence.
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

        return [...$input, ...$this->columnsOf($place)] + (PlacesOfAnAddressForm::directoryIdOf($place->id) === null ? [] : ['place_id' => $place->id]);
    }

    /** Whether the number a form sends names a town, so that its city is not asked for in words. */
    public function namesATown(mixed $placeId, mixed $country): bool
    {
        $code = AddressCountry::anyCountryIsoCode(is_scalar($country) ? (string) $country : null);

        return $code !== null && is_numeric($placeId) && AddressAbilities::isOn(AddressAbility::PlacesForm)
            && $this->places->find(country: $code, placeId: (int) $placeId)?->level === PlacesOfTheStandingLists::LEVEL_CITY;
    }

    /**
     * The place of the directory that what was sent names, or null where it names none.
     *
     * @param array<string, mixed> $input
     * @param int|null $held the place of the directory the address has already, which it may keep after it was put away
     * @throws ValidationException where it is of another country, or is offered no more
     */
    public function ofTheDirectory(array $input, ?string $country, ?int $held = null): ?Place
    {
        $directoryId = is_numeric($input['place_id'] ?? null) ? PlacesOfAnAddressForm::directoryIdOf((int) $input['place_id']) : null;
        if ($directoryId === null) {
            return null;
        }

        $place = $country === null ? null : $this->places->find(country: $country, placeId: $directoryId);
        $isOffered = $place !== null && ($directoryId === $held || ($place->status === 'active' && $this->places->formOfTheDirectory($country) !== null));
        if (!$isOffered) {
            throw ValidationException::withMessages(['city_id' => [translate('address_place_of_another_country')]]);
        }

        return $place;
    }
}
