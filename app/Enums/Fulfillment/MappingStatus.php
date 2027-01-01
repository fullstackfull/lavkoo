<?php

namespace App\Enums\Fulfillment;

/** A provider mapping only ever routes an order once an administrator (or the provider's own import) approved it. */
enum MappingStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Retired = 'retired';
    /** It was approved, and what it pointed at is no longer what it was: it waits for a person and routes nothing. */
    case Held = 'held';
    /** A person decided that the provider does not go to this place of ours. */
    case NotServed = 'not_served';

    /** There is one answer at a time for a place and a list. */
    public function takesThePlace(): bool
    {
        return in_array($this, [self::Approved, self::NotServed], true);
    }
}
