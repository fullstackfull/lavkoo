<?php

namespace App\Services\Wholesale;

use RuntimeException;

/** Something about the wholesale prices that cannot be done as it was asked, in words for whoever asked. */
final class WholesaleRefusedException extends RuntimeException
{
    public static function because(string $words): self
    {
        return new self(translate($words));
    }
}
