<?php

namespace App\Services\Markets;

use RuntimeException;

/** A row of the register that contradicts the configuration or another row. It is reported and left out, so the platform goes on as if it were not there. */
final class MarketCouldNotBeLaid extends RuntimeException
{
}
