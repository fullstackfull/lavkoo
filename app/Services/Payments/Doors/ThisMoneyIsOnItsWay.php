<?php

namespace App\Services\Payments\Doors;

use RuntimeException;

/** Thrown inside the transaction that writes another decision down: the gateway was asked to give this money back, or a person was. */
final class ThisMoneyIsOnItsWay extends RuntimeException
{
}
