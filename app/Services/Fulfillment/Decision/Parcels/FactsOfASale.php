<?php

namespace App\Services\Fulfillment\Decision\Parcels;

use App\Enums\Fulfillment\DeliveryShare;
use App\Enums\Fulfillment\HowItIsPaid;
use App\Services\Fulfillment\Support\ProviderCurrency;

/** What is true of a whole basket or order and is shared out among its parcels. Money is as the platform stores it. */
final readonly class FactsOfASale
{
    public const FROM_THE_APP = 'app';
    public const FROM_THE_WEBSITE = 'website';

    /**
     * @param float $owed what is still to be collected at the door for all of it
     * @param int|null $customerId 0 for a guest
     * @param int|null $influencerShopId the public profile that brought the customer, 0 for nobody
     * @param DeliveryShare|null $sharedBy how the delivery of an order was shared among its parcels when it was placed; null asks the choice of today
     * @param ProviderCurrency|null $currency what the money of an order is told in; that of its market for a basket
     */
    public function __construct(
        public HowItIsPaid $how,
        public float $owed = 0.0,
        public ?float $delivery = null,
        public ?int $customerId = null,
        public ?string $channel = null,
        public ?ProviderCurrency $currency = null,
        public ?int $influencerShopId = null,
        public ?DeliveryShare $sharedBy = null,
    ) {
    }

    /** Where the customer of this request buys; a queue and a command know none. */
    public static function channelOfTheRequest(): ?string
    {
        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            return null;
        }

        return request()->is('api/*') || request()->input('payment_request_from') === 'app' ? self::FROM_THE_APP : self::FROM_THE_WEBSITE;
    }
}
