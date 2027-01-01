<?php

namespace App\Enums\Fulfillment;

/** How the one delivery price of goods that leave in several parcels is shared among them. */
enum DeliveryShare: string
{
    case NotDecided = 'not_decided';
    case ByValue = 'by_value';
    case ByWeight = 'by_weight';
    case ByParcels = 'by_parcels';
    case OnTheFirst = 'on_the_first';

    public function labelKey(): string
    {
        return 'delivery_share_' . $this->value;
    }
}
