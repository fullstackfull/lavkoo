<?php

namespace App\Models\Concerns;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\CarrierParcel;
use App\Models\ProviderFulfillment;
use LogicException;

/**
 * A record of a parcel that stands for good once a shipping company may have it: what was booked is what is followed, billed and settled. Changing it
 * after that is a mistake in the code, and is refused.
 */
trait StaysAsItWasBooked
{
    public function mayStillChange(): bool
    {
        $status = ProviderFulfillment::query()->whereKey($this->provider_fulfillment_id)->value('status');

        return $status instanceof FulfillmentStatus && $status->isCancellableLocally() && !CarrierParcel::mayBeThere((int) $this->provider_fulfillment_id);
    }

    protected static function bootStaysAsItWasBooked(): void
    {
        $refuse = static function (self $record): void {
            if (!$record->mayStillChange()) {
                throw new LogicException(static::class . ' #' . $record->getKey() . ' is booked and no longer changes.');
            }
        };
        static::updating($refuse);
        static::deleting($refuse);
    }
}
