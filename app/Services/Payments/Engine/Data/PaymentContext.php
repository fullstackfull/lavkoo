<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\PaymentChannel;

/**
 * What a payment is chosen for, worked out by the server from the order or the basket and never taken from the client.
 *
 * `market` is the storefront the order is sold in and `deliverTo` where the parcel goes; the two are not one. `amount` is what is left to pay after
 * discounts, shipping and tax, as text; null only in a list shown before there is a basket, which is never enough to start a payment. `company` is who
 * sells and invoices, settled before any account is chosen.
 */
final readonly class PaymentContext
{
    /** The company of a shop that registers no companies: the shop itself. Null is something else, that nobody knows who sells. */
    public const THE_SHOP_ITSELF = 0;

    public function __construct(
        public string $market,
        public ?int $company,
        public string $currency,
        public ?string $amount,
        public PaymentChannel $channel,
        public ?string $deliverTo = null,
        public ?string $gateway = null,
        public ?ChosenWay $way = null,
    ) {
    }

    public function isEnoughToStart(): bool
    {
        return $this->company !== null && $this->amount !== null && $this->currency !== '';
    }
}
