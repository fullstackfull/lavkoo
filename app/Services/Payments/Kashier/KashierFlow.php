<?php

namespace App\Services\Payments\Kashier;

/** How a collection is asked for: on the page of Kashier, or by the server for what a customer pays with outside the shop. */
enum KashierFlow: string
{
    /** Where it is kept with the attempt. */
    public const KEPT = 'kashier_flow';

    /** Beside it, what was asked for, so that a request whose answer was lost is still known as one that may have reached the customer. */
    public const KEPT_OPERATION = 'kashier_operation';

    case PAGE = 'page';
    case INSTAPAY = 'instapay';
    case WALLET = 'wallet';
    case BASATA = 'basata';
}
