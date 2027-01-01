<?php

namespace App\Services\Fulfillment\Providers\Direct;

/** What an account of a company spoken to directly may be used for. Each is opened by itself, and every one of them is shut until somebody opens it. */
enum DirectSwitch: string
{
    case Reading = 'reading';
    case Matching = 'matching';
    case Listing = 'listing';
    case Stock = 'stock';
    case Booking = 'booking';
    case Printing = 'printing';
    case Tracking = 'tracking';
    case Cancelling = 'cancelling';
    case PickingUp = 'picking_up';
    case TakingBack = 'taking_back';
    case Exchanging = 'exchanging';
    case CollectingCash = 'collecting_cash';
    case Statements = 'statements';

    public function labelKey(): string
    {
        return 'direct_switch_' . $this->value;
    }

    /** Whether opening this lets something be made or changed at the company. */
    public function changesSomethingThere(): bool
    {
        return in_array($this, [self::Listing, self::Booking, self::Cancelling, self::PickingUp, self::TakingBack, self::Exchanging, self::CollectingCash], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
