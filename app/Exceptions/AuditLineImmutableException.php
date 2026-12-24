<?php

namespace App\Exceptions;

use LogicException;

/** A change to a line of the panel's audit trail that was asked for through the application. There is none that is allowed. */
class AuditLineImmutableException extends LogicException
{
    public static function forAnyChange(): self
    {
        return new self('The audit trail is append only: a line is never changed or deleted through the application.');
    }
}
