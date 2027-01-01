<?php

namespace App\Services\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Models\Warehouse;
use App\Services\Address\AddressCatalog;
use App\Services\Address\AddressCountry;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Where a warehouse stands, from the same lists an address of a customer is chosen from. All of it may be left out. */
class PlaceOfAWarehouse
{
    public function __construct(private readonly AddressCatalog $catalog)
    {
    }

    public static function isAskedFor(): bool
    {
        return AddressAbilities::isOn(AddressAbility::PlacesForm) && Schema::hasColumn((new Warehouse())->getTable(), 'city_id');
    }

    /**
     * @param array<string, mixed> $input
     * @return array{country_code?: string|null, region_id?: int|null, city_id?: int|null} nothing while the form is off or no country was sent
     * @throws ValidationException where the place is of another country, or is offered no more
     */
    public function read(array $input): array
    {
        $country = $input['country'] ?? null;
        if (!self::isAskedFor() || !is_string($country) || $country === '') {
            return [];
        }

        $code = AddressCountry::anyCountryIsoCode($country);
        $regionId = $this->number($input['region_id'] ?? null);
        $cityId = $this->number($input['city_id'] ?? null);
        $region = $regionId === null ? null : $this->catalog->region(regionId: $regionId);

        $isOfTheCountry = $regionId === null ? $cityId === null : $region !== null && $region->country_code === $code;
        if ($code === null || !$isOfTheCountry || ($cityId !== null && $this->catalog->activeCityInRegion(cityId: $cityId, regionId: $regionId) === null)) {
            throw ValidationException::withMessages([$code === null ? 'country' : 'city_id' => [translate('address_place_of_another_country')]]);
        }

        return ['country_code' => $code, 'region_id' => $regionId, 'city_id' => $cityId];
    }

    private function number(mixed $value): ?int
    {
        return is_scalar($value) && (int) $value > 0 ? (int) $value : null;
    }
}
