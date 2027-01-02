<?php

namespace App\Services\Fulfillment\Providers\Mylerz;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\OperationMode;
use App\Services\Fulfillment\Providers\Direct\DirectAccount;

/**
 * One account of Mylerz as this shop keeps it, worked with by hand.
 *
 * No public interface for merchants of Egypt was found: not in this project and not on mylerz.com (delivery, supply chain, business, contact and the front
 * page, read 2027-01-01). So there is no address here, no sign-in and no client, and nothing in this code can send anything to the company.
 */
final readonly class MylerzAccount extends DirectAccount
{
    public const CODE = 'mylerz';

    /** Booking at Mylerz can only be rehearsed, and the rehearsal is this: a parcel is planned and written in a file for a person to enter there. */
    public function writesAFileForReview(): bool
    {
        return $this->modeOf(CarrierOperation::BookParcel) === OperationMode::Simulated;
    }
}
