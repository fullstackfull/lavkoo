<?php

namespace App\Enums\Odoo;

/** How two shops that sell the same units are kept from selling the last one twice. */
enum StockSharing: string
{
    /** Each shop has a location of its own in Odoo, so its units are nobody else's. */
    case OwnLocation = 'own_location';

    /** The shops share the units, and Odoo is asked to hold them before a customer pays. */
    case CentralHold = 'central_hold';
}
