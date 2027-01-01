<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Models\Order;
use App\Services\Address\AddressSnapshot;
use App\Services\Fulfillment\Providers\Oto\OtoOrderBody;
use App\Services\Fulfillment\Support\MarketPhone;

/** Who a parcel is for and where their door is, as the address kept with the order says it. The place itself comes in the company's own words, from its list. */
final readonly class EntrustedAddress
{
    /** The shortest line Bosta takes as an address; a door that is told in less is no door for anybody. */
    public const SHORTEST_LINE = 6;

    private function __construct(
        public string $firstName,
        public string $lastName,
        public ?string $mobile,
        public string $line,
        public ?string $building,
        public ?string $floor,
        public ?string $apartment,
    ) {
    }

    public static function of(Order $order, string $country): self
    {
        $address = OtoOrderBody::addressOf($order);
        [$first, $last] = array_pad(preg_split('/\s+/u', trim(AddressSnapshot::plain($address, 'contact_person_name')), 2) ?: [], 2, '');
        $national = MarketPhone::nationalNumberFor($country, AddressSnapshot::plain($address, 'phone'));

        return new self(
            firstName: $first,
            lastName: $last,
            // Every example of both companies writes a number the way it is dialled inside the country, with its zero.
            mobile: $national === null ? null : '0' . ltrim($national, '0'),
            line: AddressSnapshot::streetLine($address),
            building: AddressSnapshot::plain($address, 'building_number') ?: null,
            floor: AddressSnapshot::plain($address, 'floor') ?: null,
            apartment: AddressSnapshot::plain($address, 'apartment') ?: null,
        );
    }

    /** The key of what is missing, null where a courier could find the door. */
    public function missing(): ?string
    {
        return match (true) {
            $this->firstName === '' => 'entrusted_receiver_has_no_name',
            mb_strlen($this->line) < self::SHORTEST_LINE => 'entrusted_address_is_too_short',
            $this->mobile === null => 'hold_phone_invalid',
            default => null,
        };
    }

    /** @param array<string, mixed> $fields @return array<string, mixed> without what is not known */
    public static function filled(array $fields): array
    {
        return array_filter($fields, static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);
    }
}
