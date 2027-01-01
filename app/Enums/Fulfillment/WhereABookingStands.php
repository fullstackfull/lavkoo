<?php

namespace App\Enums\Fulfillment;

/** Whether a parcel is booked somewhere. A lost answer is `Unknown` for as long as nobody looked it up, and time alone never makes it `NotBooked`. */
enum WhereABookingStands: string
{
    case NotBooked = 'not_booked';
    case Booked = 'booked';
    case Unknown = 'unknown';
}
