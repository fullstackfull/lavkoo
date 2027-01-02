<?php

namespace App\Services\Geography\Data;

/** The place of an address as a carrier is asked about it: the city of our lists where the address names one, and otherwise what was written. */
final readonly class PlaceAsked
{
    public function __construct(public ?int $cityId = null, public ?string $city = null, public ?string $region = null, public ?int $directoryId = null)
    {
    }

    /** @param object|array<string, mixed>|null $address a saved address, or the copy an order keeps */
    public static function of(object|array|null $address): self
    {
        $written = static fn (string $key): ?string => is_scalar($value = data_get($address, $key)) && trim((string) $value) !== '' ? trim((string) $value) : null;

        $number = static fn (string $key): ?int => is_numeric($value = data_get($address, $key)) && (int) $value > 0 ? (int) $value : null;

        return new self(cityId: $number('city_id'), city: $written('city'), region: $written('state'), directoryId: $number('geo_place_id'));
    }
}
