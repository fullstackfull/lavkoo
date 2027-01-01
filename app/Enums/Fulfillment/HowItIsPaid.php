<?php

namespace App\Enums\Fulfillment;

enum HowItIsPaid: string
{
    case Paid = 'paid';
    case PartlyPaid = 'partly_paid';
    /** Paid by a company for later payments, which collects by itself: no cash is ever asked at the door. */
    case Instalments = 'instalments';
    case AtTheDoor = 'at_the_door';

    public function labelKey(): string
    {
        return 'paid_' . $this->value;
    }
}
