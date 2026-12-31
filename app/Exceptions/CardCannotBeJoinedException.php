<?php

namespace App\Exceptions;

use RuntimeException;

/** Two products that may not stand on one card. The message is what the person who asked reads. */
final class CardCannotBeJoinedException extends RuntimeException
{
    public static function because(string $words): self
    {
        return new self(translate($words));
    }
}
