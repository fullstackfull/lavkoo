<?php

namespace App\Services\Shipping;

use RuntimeException;

/** A cross-border route rate was not written, and the message says why (H1-07). Nothing was stored and nothing was audited. */
class RouteRateNotRecorded extends RuntimeException
{
}
