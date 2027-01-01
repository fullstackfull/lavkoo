<?php

namespace App\Enums\Fulfillment;

/** What can happen to a parcel beside its booking, its waybill and its cancellation, which have ways of their own. */
enum StepOfAParcel: string
{
    case Pickup = 'pickup';
    case PickupChange = 'pickup_change';
    case BringBack = 'bring_back';
    case Exchange = 'exchange';
    /** The company goes to the customer once more, for cash that is still owed and without goods. */
    case CollectCash = 'collect_cash';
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

    public function goesToTheCustomer(): bool
    {
        return $this->bringsGoodsBack() || $this === self::CollectCash;
    }

    public function labelKey(): string
    {
        return 'parcel_step_' . $this->value;
    }
}
