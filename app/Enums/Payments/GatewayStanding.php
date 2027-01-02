<?php

namespace App\Enums\Payments;

/** What stands behind the name of a gateway in this shop. Only CONNECTED and ADDON may ever start a payment. */
enum GatewayStanding: string
{
    case CONNECTED = 'connected';
    case ADDON = 'addon';
    case NAME_ONLY = 'name_only';
    case NEEDS_CONTRACT = 'needs_contract';
    case MANUAL = 'manual';
    case INTERNAL = 'internal';

    public function mayStartAPayment(): bool
    {
        return $this === self::CONNECTED || $this === self::ADDON;
    }
}
