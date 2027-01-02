<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\PaymentChannel;
use App\Services\Shipping\DestinationCountryCode;
use App\Services\Storefront\StorefrontCountry;

/**
 * What a payment is chosen for, worked out by the server from the order or the basket and never taken from the client.
 *
 * `market` is the storefront the order is sold in and `deliverTo` where the parcel goes; the two are not one. `amount` is what is left to pay after
 * discounts, shipping and tax, as text; null only in a list shown before there is a basket, which is never enough to start a payment. `company` is who
 * sells and invoices, settled before any account is chosen.
 *
 * `goods` are the numbers of the products that are paid for, an empty list where money is no price of goods, and null where nobody said; `order` is the order they
 * stand in, where there is one. `site` is the domain
 * or the app the customer stands in and `displayCurrency` what the price was shown in, both null where it is not known.
 */
final readonly class PaymentContext
{
    /** The company of a shop that registers no companies: the shop itself. Null is something else, that nobody knows who sells. */
    public const THE_SHOP_ITSELF = 0;

    /** @param list<int>|null $goods */
    public function __construct(
        public string $market,
        public ?int $company,
        public string $currency,
        public ?string $amount,
        public PaymentChannel $channel,
        public ?string $deliverTo = null,
        public ?string $gateway = null,
        public ?array $goods = null,
        public ?int $order = null,
        public ?string $site = null,
        public ?string $displayCurrency = null,
        public ?ChosenWay $way = null,
        public ?PaysFrom $paysFrom = null,
    ) {
    }

    public function forGateway(string $gateway): self
    {
        return new self(...[...get_object_vars($this), 'gateway' => $gateway]);
    }

    public function from(?PaysFrom $payer): self
    {
        return new self(...[...get_object_vars($this), 'paysFrom' => $payer]);
    }

    /** The same payment with this way chosen, or with none. */
    public function by(?ChosenWay $way): self
    {
        return new self(...[...get_object_vars($this), 'way' => $way]);
    }

    /** Where the goods go, by two letters. Without an address it is the country of the shop; an address nobody can read is no country at all. */
    public function orderCountry(): ?string
    {
        return blank($this->deliverTo) ? StorefrontCountry::of($this->market) : DestinationCountryCode::of($this->deliverTo);
    }

    public function isInAnApp(): bool
    {
        return in_array($this->channel, [PaymentChannel::ANDROID, PaymentChannel::IOS], true);
    }

    public function isEnoughToStart(): bool
    {
        return $this->company !== null && $this->amount !== null && $this->currency !== '';
    }
}
