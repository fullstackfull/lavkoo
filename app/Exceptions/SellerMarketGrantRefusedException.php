<?php

namespace App\Exceptions;

use RuntimeException;

/** A change of a seller's markets that the operator asked for on the server and that cannot be made. The message says why, in words the operator can act on. */
class SellerMarketGrantRefusedException extends RuntimeException
{
}
