<?php

namespace App\Enums\Fulfillment;

/** What the question "who ships this parcel" came to. Only `Chosen` names a company. */
enum WhoShipsOutcome: string
{
    /** Nothing the owner set up speaks of this parcel: it goes the way it always went, and nothing about it changes. */
    case AsBefore = 'as_before';
    case Chosen = 'chosen';
    /** Somebody was meant for it and none of them may or can. */
    case NobodyMay = 'nobody_may';
    /** Several may, and nothing the owner said tells them apart. */
    case Undecided = 'undecided';
    /** The parcel is booked, or may be: nobody else is asked until that is known. */
    case AlreadyBooked = 'already_booked';

    /** May the parcel be promised to a customer and paid for? */
    public function canBePromised(): bool
    {
        return $this === self::AsBefore || $this === self::Chosen || $this === self::AlreadyBooked;
    }

    public function labelKey(): string
    {
        return 'who_ships_' . $this->value;
    }
}
