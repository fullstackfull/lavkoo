<?php

namespace App\Services\Markets;

use RuntimeException;

/**
 * A record names a market that was added from the panel, and the register that describes it is switched off or cannot be read. What is asked is refused: any
 * other answer would count the money of that market in riyals. A job that is refused fails as any other does, and can be run again once the register is back.
 */
final class MarketIsNotInForce extends RuntimeException
{
    public static function named(string $code): self
    {
        return new self("{$code} is a market of the register, and the register is switched off or could not be read, so its currency is not known.");
    }
}
