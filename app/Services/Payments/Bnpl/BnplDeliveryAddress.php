<?php

namespace App\Services\Payments\Bnpl;

/**
 * Where the goods are going (D2-09).
 *
 * **Every field is personal data**, under the rule {@see BnplCustomer} states: for the adapter only, never logged, never stored on the attempt.
 */
final readonly class BnplDeliveryAddress
{
    /**
     * @param string $line the street text, with the district where the address has one of its own
     * @param string|null $postalCode exactly as the customer typed it, never derived from the National Address
     * @param string|null $country ISO 3166-1 alpha-2, null when the stored text names no country anybody can read
     */
    public function __construct(
        public string $line,
        public ?string $city,
        public ?string $region,
        public ?string $postalCode,
        public ?string $country,
    ) {
    }
}
