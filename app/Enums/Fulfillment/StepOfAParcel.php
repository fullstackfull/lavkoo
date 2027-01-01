<?php

namespace App\Enums\Fulfillment;

/** What can happen to a parcel beside its booking, its waybill and its cancellation, which have ways of their own. */
enum StepOfAParcel: string
{
    case Pickup = 'pickup';
    case PickupChange = 'pickup_change';
    case BringBack = 'bring_back';
    case Exchange = 'exchange';
    case ProofOfDelivery = 'proof_of_delivery';
    case FailedTry = 'failed_try';

    /** The company tells these; nobody asks for them. */
    public function isTold(): bool
    {
        return in_array($this, [self::ProofOfDelivery, self::FailedTry], true);
    }

    public function bringsGoodsBack(): bool
    {
        return in_array($this, [self::BringBack, self::Exchange], true);
    }

    public function labelKey(): string
    {
        return 'parcel_step_' . $this->value;
    }
}
