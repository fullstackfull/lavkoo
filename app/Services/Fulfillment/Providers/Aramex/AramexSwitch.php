<?php

namespace App\Services\Fulfillment\Providers\Aramex;

/** What an account of Aramex may be used for. Each is opened by itself, and every one of them is shut until somebody opens it. */
enum AramexSwitch: string
{
    case Places = 'places';
    case Pricing = 'pricing';
    case Booking = 'booking';
    case Printing = 'printing';
    case Pickup = 'pickup';
    case Tracking = 'tracking';
    case Returning = 'returning';
    case Collecting = 'collecting';
    /** A road between two countries is opened besides this, by name, in `roads`. */
    case International = 'international';

    public function labelKey(): string
    {
        return 'aramex_switch_' . $this->value;
    }

    /** Whether opening this lets something be made or changed at Aramex. */
    public function changesSomethingThere(): bool
    {
        return in_array($this, [self::Booking, self::Printing, self::Pickup, self::Returning], true);
    }
}
