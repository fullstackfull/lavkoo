<?php

namespace App\Enums\Fulfillment;

/** What a company is wanted for. One company may be chosen for one of them and another for the next. */
enum ParcelJob: string
{
    case Deliver = 'deliver';
    case BringBack = 'bring_back';
    case Exchange = 'exchange';

    public function role(string $from, string $to): CarrierRole
    {
        return match ($this) {
            self::Deliver => CarrierRole::ofDelivery($from, $to),
            self::BringBack => CarrierRole::Returning,
            self::Exchange => CarrierRole::Exchanging,
        };
    }

    /** What has to be open for it, where the company does not prepare the goods itself. */
    public function operation(): CarrierOperation
    {
        return match ($this) {
            self::Deliver => CarrierOperation::BookParcel,
            self::BringBack => CarrierOperation::BookReturn,
            self::Exchange => CarrierOperation::BookExchange,
        };
    }

    public function labelKey(): string
    {
        return 'parcel_job_' . $this->value;
    }
}
