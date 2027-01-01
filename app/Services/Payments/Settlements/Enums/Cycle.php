<?php

namespace App\Services\Payments\Settlements\Enums;

/** How often a provider draws up what it owes. */
enum Cycle: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case TwiceAMonth = 'twice_a_month';
    case Monthly = 'monthly';
    case WhenAsked = 'when_asked';

    public function inWords(): string
    {
        return translate('settlement_cycle_' . $this->value);
    }
}
