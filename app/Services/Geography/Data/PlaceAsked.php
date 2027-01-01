<?php

namespace App\Services\Geography\Data;

/** The place of an address as a carrier is asked about it: the city of our lists where the address names one, and otherwise what was written. */
final readonly class PlaceAsked
{
    public function __construct(public ?int $cityId = null, public ?string $city = null, public ?string $region = null)
    {
    }

    /** @param object|array<string, mixed>|null $address a saved address, or the copy an order keeps */
    public static function of(object|array|null $address): self
    {
        $cityId = data_get($address, 'city_id');
        $written = static fn (string $key): ?string => is_scalar($value = data_get($address, $key)) && trim((string) $value) !== '' ? trim((string) $value) : null;

        return new self(cityId: is_numeric($cityId) && (int) $cityId > 0 ? (int) $cityId : null, city: $written('city'), region: $written('state'));
    }
}
