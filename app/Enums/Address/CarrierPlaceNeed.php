<?php

namespace App\Enums\Address;

/** What a carrier has to be told of a place before it can take a parcel there. */
enum CarrierPlaceNeed: string
{
    case LinkedPlace = 'linked_place';
    case WrittenCity = 'written_city';
    case Country = 'country';

    public static function of(string $carrier): self
    {
        return self::tryFrom((string) config("address_coverage.carriers.{$carrier}.needs")) ?? self::LinkedPlace;
    }
}
