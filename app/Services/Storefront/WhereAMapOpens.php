<?php

namespace App\Services\Storefront;

/**
 * Where a map opens: at the place it is about, else at the place of the shop, else in the capital of the shop's country.
 *
 * The maps used to open in Sydney while no place was set, and the page of the general settings stored Sydney as the place of the shop with every other field that was
 * saved there. Nobody sells from that point, so a pair that is exactly it says that no place was chosen.
 */
final class WhereAMapOpens
{
    private const NOBODY_CHOSE_IT = [-33.8688, 151.2195];

    /** @return array{lat: mixed, lng: mixed} */
    public static function at(mixed $latitude = null, mixed $longitude = null): array
    {
        return self::isChosen($latitude, $longitude) ? ['lat' => $latitude, 'lng' => $longitude] : (self::chosen(getWebConfig(name: 'default_location')) ?? HomeCountry::capital());
    }

    /** @return array{lat: mixed, lng: mixed}|null the place the shop keeps, where somebody chose it on the map */
    public static function chosen(mixed $kept): ?array
    {
        return is_array($kept) && self::isChosen($kept['lat'] ?? null, $kept['lng'] ?? null) ? $kept : null;
    }

    /** What the apps are told: the setting as it is kept, and a place in the shop's country where the setting is the one nobody chose. */
    public static function asTheAppsReadIt(): mixed
    {
        $kept = getWebConfig(name: 'default_location');

        return is_array($kept) && self::isTheOneNobodyChose($kept['lat'] ?? null, $kept['lng'] ?? null) ? self::at() : $kept;
    }

    /** Whether a pair names a place somebody chose: not an empty one, not a zero and not Sydney. */
    public static function isChosen(mixed $latitude, mixed $longitude): bool
    {
        return ((float) $latitude || (float) $longitude) && !self::isTheOneNobodyChose($latitude, $longitude);
    }

    private static function isTheOneNobodyChose(mixed $latitude, mixed $longitude): bool
    {
        return [(float) $latitude, (float) $longitude] === self::NOBODY_CHOSE_IT;
    }
}
