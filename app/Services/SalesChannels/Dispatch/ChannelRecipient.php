<?php

namespace App\Services\SalesChannels\Dispatch;

use App\Services\Fulfillment\Support\MarketPhone;
use LogicException;
use SensitiveParameter;

/**
 * What a provider needs to deliver ONE order, read from the channel at the moment of dispatch: the recipient's name, a mobile number, one line of street text and the city.
 * Nothing else about the buyer is ever read for this (no buyer name, e-mail, postal code, identity or tax number, gift message).
 *
 * It is judged by the countries the order may be delivered in, which its caller asks of {@see ChannelOrderMarket::destinationsOf()}: Saudi Arabia, or the market of the account and the ones
 * a route is open to from there once an order says its market.
 *
 * It lives in memory only. It cannot be serialised (so it cannot reach a queued job, the cache or a session), it prints nothing when dumped, and its arguments are hidden from
 * stack traces. The one thing that may leave it is the legacy-shaped address array a provider's payload builder reads, and only the order materializer asks for that.
 */
final readonly class ChannelRecipient
{
    /** The market whose number has had a reason of its own since before there was another market to name. */
    private const SAUDI_ARABIA = 'SA';

    public function __construct(
        #[SensitiveParameter] private string $name,
        #[SensitiveParameter] private string $phone,
        #[SensitiveParameter] private string $addressLine,
        #[SensitiveParameter] private string $city,
        #[SensitiveParameter] private ?string $state,
        private string $country,
    ) {
    }

    /**
     * What is missing or unusable, as stable codes (never the values): empty when the provider can be sent this recipient.
     *
     * @param list<string> $destinations the countries the order may be delivered in, the one its account sells in first; none for an account that names none
     * @return list<string>
     */
    public function problems(array $destinations): array
    {
        $problems = [];
        $country = $this->countryOfTheNumber($destinations);
        if (trim($this->name) === '') {
            $problems[] = 'name_missing';
        }
        if (trim($this->phone) === '') {
            $problems[] = 'phone_missing';
        } elseif (MarketPhone::nationalNumberFor($country, $this->phone) === null) {
            $problems[] = $country === self::SAUDI_ARABIA ? 'phone_not_a_saudi_mobile' : 'phone_not_of_the_market';
        }
        if (trim($this->addressLine) === '') {
            $problems[] = 'address_missing';
        }
        if (trim($this->city) === '') {
            $problems[] = 'city_missing';
        }
        if (!in_array(strtoupper($this->country), $destinations, true)) {
            $problems[] = 'country_not_supported';
        }

        return $problems;
    }

    /**
     * @param list<string> $destinations as for {@see problems()}
     * @return array<string, mixed> the keys of `orders.shipping_address_data` that the Torod Point and M5AZN payload builders read (the address row's old shape)
     */
    public function shippingAddressData(array $destinations): array
    {
        return [
            'contact_person_name' => trim($this->name),
            'phone' => MarketPhone::nationalNumberFor($this->countryOfTheNumber($destinations), $this->phone) ?? '',
            'address' => trim($this->addressLine),
            'city' => trim($this->city),
            'state' => $this->state === null ? null : trim($this->state),
            'country' => strtoupper($this->country),
            'email' => '',
            'zip' => null,
        ];
    }

    /**
     * Whose number the buyer's has to be: the country's the parcel goes to, because that is where the courier calls it, and the account's own while the parcel may not go there.
     *
     * @param list<string> $destinations
     */
    private function countryOfTheNumber(array $destinations): ?string
    {
        $country = strtoupper($this->country);

        return in_array($country, $destinations, true) ? $country : ($destinations[0] ?? null);
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['recipient' => 'not shown'];
    }

    /** @throws LogicException */
    public function __serialize(): array
    {
        throw new LogicException('A buyer recipient is never serialised.');
    }

    /** @param array<string, mixed> $data @throws LogicException */
    public function __unserialize(array $data): void
    {
        throw new LogicException('A buyer recipient is never serialised.');
    }
}
