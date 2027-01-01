<?php

namespace App\Services\Payments\Settlements\Enums;

/** What a provider takes a charge for. */
enum ChargedFor: string
{
    case Collection = 'collection';
    case Refund = 'refund';
    case Dispute = 'dispute';
    case Transfer = 'transfer';
    case Conversion = 'conversion';

    public function inWords(): string
    {
        return translate('charged_for_' . $this->value);
    }
}
