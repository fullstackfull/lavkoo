<?php

namespace App\Services\Address;

use App\Models\AddressCity;
use App\Services\Geography\Address\PlacesOfAnAddressForm;
use App\Services\Geography\Address\PlacesOfTheStandingLists;
use App\Services\Geography\Data\Place;
use App\Services\Localization\LanguageOfAFolder;
use Illuminate\Database\Eloquent\Model;

/**
 * What an order remembers about where it was sent, and how the pages read it back.
 *
 * `orders.shipping_address_data` and `billing_address_data` hold a copy of the address as it was when the order was placed, so
 * editing or deleting the address later never rewrites a past order. `build()` makes that copy: every old key (including `zip`)
 * exactly as before, plus the structured fields and the NAMES of the region and city at that moment, so the order still reads
 * correctly after a city is renamed or switched off. The readers below take either the decoded snapshot or an address row.
 */
final class AddressSnapshot
{
    public const SCHEMA_UNIFIED = 'unified';

    public const SCHEMA_LEGACY = 'legacy';

    /**
     * @param object|array<string, mixed> $address a ShippingAddress, a row or an array
     * @return array<string, mixed>
     */
    public static function build(object|array $address): array
    {
        $data = self::toArray($address);
        $data['zip'] = $data['zip'] ?? null;

        $cityId = isset($data['city_id']) && (int) $data['city_id'] > 0 ? (int) $data['city_id'] : null;
        $city = $cityId === null || !AddressSchema::mastersReady() ? null : AddressCity::query()->with('region')->find($cityId);

        $data['city_id'] = $city?->id;
        $data['region_id'] = $city?->region_id;
        $data['city_name_ar'] = $city?->name_ar;
        $data['city_name_en'] = $city?->name_en;
        $data['region_name_ar'] = $city?->region?->name_ar;
        $data['region_name_en'] = $city?->region?->name_en;
        $data = [...$data, ...self::namesOfTheDirectory($data, hasCity: $city !== null)];
        $data['district'] = $data['district'] ?? null;
        $data['national_address'] = $city === null ? null : ($data['national_address'] ?? null);
        $data['address_schema'] = $city !== null && $data['national_address'] !== null ? self::SCHEMA_UNIFIED : self::SCHEMA_LEGACY;

        return $data;
    }

    /**
     * The names of a place of the directory as they are at this moment. An address without one gets no key it did not have.
     *
     * @param array<string, mixed> $data
     * @return array<string, string|null>
     */
    private static function namesOfTheDirectory(array $data, bool $hasCity): array
    {
        $country = AddressCountry::anyCountryIsoCode(is_string($data['country'] ?? null) ? $data['country'] : null);
        $placeId = (int) ($data['geo_place_id'] ?? 0);
        $place = $hasCity || $placeId < 1 || $country === null
            ? null
            : app(PlacesOfAnAddressForm::class)->find(country: $country, placeId: PlacesOfAnAddressForm::placeIdOfTheDirectory($placeId));
        if ($place === null) {
            return [];
        }

        $isATown = $place->level === PlacesOfTheStandingLists::LEVEL_CITY;
        $names = static fn (Place $named, string $of): array => [$of . '_name_ar' => $named->names['ar'] ?? $named->name, $of . '_name_en' => $named->names['en'] ?? $named->name];
        $divisionId = array_column($place->path, 'id', 'level')[PlacesOfTheStandingLists::LEVEL_REGION] ?? null;
        $division = $isATown ? ($divisionId === null ? null : app(PlacesOfAnAddressForm::class)->find(country: $country, placeId: $divisionId)) : $place;

        return ($isATown ? $names($place, 'city') : []) + ($division === null ? [] : $names($division, 'region'));
    }

    /** @param object|array<string, mixed> $snapshot */
    public static function isUnified(object|array $snapshot): bool
    {
        return self::value($snapshot, 'address_schema') === self::SCHEMA_UNIFIED;
    }

    /** The city as the snapshot names it in the given language, or the old free-text city of a legacy address. */
    public static function cityName(object|array $snapshot, ?string $locale = null): ?string
    {
        $structured = self::value($snapshot, self::isArabic($locale) ? 'city_name_ar' : 'city_name_en');

        return self::filled($structured) ? (string) $structured : self::text(self::value($snapshot, 'city'));
    }

    public static function regionName(object|array $snapshot, ?string $locale = null): ?string
    {
        $structured = self::value($snapshot, self::isArabic($locale) ? 'region_name_ar' : 'region_name_en');

        return self::filled($structured) ? (string) $structured : self::text(self::value($snapshot, 'state'));
    }

    public static function nationalAddress(object|array $snapshot): ?string
    {
        return self::text(self::value($snapshot, 'national_address'));
    }

    public static function district(object|array $snapshot): ?string
    {
        return self::text(self::value($snapshot, 'district'));
    }

    /**
     * The one line of address text a provider's address field takes: the street text, with the district after it unless the street
     * text already names it. An old copy has no district and gives its address text exactly as it was typed.
     */
    public static function streetLine(object|array $snapshot): string
    {
        $street = trim((string) (self::value($snapshot, 'address') ?? ''));
        $district = (string) self::district($snapshot);

        return $district === '' || mb_stripos($street, $district) !== false ? $street : ($street === '' ? $district : $street . ', ' . $district);
    }

    /** The postal code exactly as it was typed, or null: never anything derived from the National Address. */
    public static function zip(object|array $snapshot): ?string
    {
        return self::text(self::value($snapshot, 'zip'));
    }

    /** A value of the copy as one trimmed line of text; anything that is not text or a whole number (a list, an object, a flag) is nothing. */
    public static function plain(object|array $snapshot, string $key): string
    {
        $value = self::value($snapshot, $key);

        return is_string($value) || is_int($value) ? trim((string) $value) : '';
    }

    /** @param object|array<string, mixed> $snapshot */
    public static function value(object|array $snapshot, string $key): mixed
    {
        return is_array($snapshot) ? ($snapshot[$key] ?? null) : ($snapshot->{$key} ?? null);
    }

    /** @return array<string, mixed> */
    private static function toArray(object|array $address): array
    {
        return match (true) {
            is_array($address) => $address,
            $address instanceof Model => $address->attributesToArray(),
            default => get_object_vars($address),
        };
    }

    /** Only Arabic reads the Arabic name; every other language reads the one in its own letters, as the lists of cities do. */
    private static function isArabic(?string $locale): bool
    {
        return LanguageOfAFolder::isArabic($locale ?? app()->getLocale());
    }

    private static function filled(mixed $value): bool
    {
        return (is_string($value) && trim($value) !== '') || is_int($value);
    }

    private static function text(mixed $value): ?string
    {
        return self::filled($value) ? trim((string) $value) : null;
    }
}
