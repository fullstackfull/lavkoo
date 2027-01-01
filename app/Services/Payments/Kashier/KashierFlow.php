<?php

namespace App\Services\Payments\Kashier;

/** How a collection is asked for: on the page of Kashier, or by the server for what a customer pays with outside the shop. */
enum KashierFlow: string
{
    /** Where it is kept with the attempt. */
    public const KEPT = 'kashier_flow';

    case PAGE = 'page';
    case INSTAPAY = 'instapay';
    case WALLET = 'wallet';
    case BASATA = 'basata';

    /** Money may still come for an open one of these after another was begun, so that one is ended first. */
    public function mustEndBefore(self $next): bool
    {
        return $this === self::INSTAPAY || ($this !== self::PAGE && $this === $next);
    }
}
