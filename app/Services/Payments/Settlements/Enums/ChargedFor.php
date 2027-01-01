<?php

namespace App\Services\Payments\Settlements\Enums;

/** What a provider takes a charge for. */
enum ChargedFor: string
{
    case Collection = 'collection';
    /** The part of a customer's instalments the shop carries, beside the fee. What the credit costs the customer is no charge here. */
    case Instalments = 'instalments';
    case Refund = 'refund';
    case Dispute = 'dispute';
    case Transfer = 'transfer';
    case Conversion = 'conversion';

    public function inWords(): string
    {
        return translate('charged_for_' . $this->value);
    }
}
