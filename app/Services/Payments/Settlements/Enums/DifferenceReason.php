<?php

namespace App\Services\Payments\Settlements\Enums;

/** Why two sides differ, in the words a person chose. None of them books anything. */
enum DifferenceReason: string
{
    case Rounding = 'rounding';
    case RateOfTheProvider = 'rate_of_the_provider';
    case ChargeOfTheBank = 'charge_of_the_bank';
    case TariffChanged = 'tariff_changed';
    case FeeKeptOnRefund = 'fee_kept_on_refund';
    case ClaimedFromTheProvider = 'claimed_from_the_provider';
    case TwoMovements = 'two_movements';
    case OurMistake = 'our_mistake';
    case Other = 'other';

    public function inWords(): string
    {
        return translate('settlement_reason_' . $this->value);
    }
}
