<?php

namespace App\Services\Fulfillment\Decision\Data;

/**
 * Where a parcel goes, by the numbers of our own directory. No name, telephone or street is in it. What is missing is null and agrees to nothing: an address
 * without a country is not an address abroad.
 */
final readonly class DestinationAsked
{
    /** @param list<string>|null $areas the service areas it lies in */
    public function __construct(
        public ?string $country,
        public ?int $governorateId = null,
        public ?int $cityId = null,
        public ?int $centreId = null,
        public ?int $districtId = null,
        public ?int $villageId = null,
        public ?string $postcode = null,
        public ?array $areas = null,
    ) {
    }
}
