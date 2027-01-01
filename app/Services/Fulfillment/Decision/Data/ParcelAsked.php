<?php

namespace App\Services\Fulfillment\Decision\Data;

use App\Enums\Fulfillment\ParcelJob;
use App\Enums\Fulfillment\WhereABookingStands;
use Carbon\CarbonInterface;

/**
 * One parcel, as far as the question "who ships it" goes: goods that leave one place together. Whoever asks splits a basket by where the goods lie and who
 * holds them first, and asks once for each.
 *
 * A parcel that is brought back or exchanged is described by the way it went out: from our place to the customer.
 */
final readonly class ParcelAsked
{
    /**
     * @param string|null $from the country the goods really leave from: never the country of the storefront because the goods are shown there
     * @param list<LineAsked> $lines
     * @param AccountOfACompany|null $heldBy the company whose store the goods lie in, whether they are its own or ours; null for a place of the shop
     * @param bool $suppliedByHolder the goods are the holder's own: a supplier sends them, and nobody else is ever asked to
     * @param string|null $speed normal, fast or scheduled; null where the customer was not asked
     * @param bool|null $isMixed whether the basket it comes from leaves in several parcels
     * @param CarbonInterface|null $at the moment it is asked for, now where it is not said
     * @param string|null $customerPays what the customer pays for the delivery of this parcel, in the currency of the parcel
     * @param string|null $reference what its decision is kept under, for a parcel of an order that is there
     * @param AccountOfACompany|null $broughtBy the account the goods went out with, for goods that come back or are exchanged
     * @param string|null $clock the time zone the days and the last hour of a rule are read in
     */
    public function __construct(
        public ParcelJob $job,
        public SellerAsked $seller,
        public ?string $from,
        public DestinationAsked $to,
        public array $lines,
        public PaymentAsked $payment,
        public ?int $warehouseId = null,
        public ?AccountOfACompany $heldBy = null,
        public bool $suppliedByHolder = false,
        public ?string $currency = null,
        public ?string $speed = null,
        public ?string $deliveryPolicy = null,
        public ?bool $isMixed = null,
        public ?CarbonInterface $at = null,
        public ?string $clock = null,
        public ?ManualChoice $choice = null,
        public WhereABookingStands $booking = WhereABookingStands::NotBooked,
        public ?string $customerPays = null,
        public ?string $reference = null,
        public ?AccountOfACompany $broughtBy = null,
        public ?string $broughtByService = null,
    ) {
    }

    public function weightGrams(): ?int
    {
        $sum = 0;
        foreach ($this->lines as $line) {
            if ($line->weightGrams === null) {
                return null;
            }
            $sum += $line->weightGrams * $line->quantity;
        }

        return $sum;
    }
}
