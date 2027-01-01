<?php

namespace App\Services\Fulfillment\Decision\Trying;

use App\Services\Fulfillment\Decision\Data\KeptPrice;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Decision\Data\WhoShips;

/** What would become of a parcel: who would ship it, who would not and why, and the money. An amount that is not known is null and never a zero. */
final readonly class TriedOrder
{
    /**
     * @param string|null $netCash what is left of the cash at the door after the carrier has taken its price and the tax its contract states, in the currency of the cash
     * @param list<Reason> $open what about the money could not be told
     */
    public function __construct(
        public ParcelAsked $parcel,
        public WhoShips $answer,
        public ?string $customerPays,
        public ?KeptPrice $carrierCost,
        public ?string $netCash,
        public array $open = [],
    ) {
    }
}
