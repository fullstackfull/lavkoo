<?php

namespace App\Services\Odoo\Purchases;

use RuntimeException;

/** Something an operation needs is not there yet, or nobody decided it: the work stops with a stable code before anything is sent, and is taken up again. */
final class NotYet extends RuntimeException
{
    public function __construct(public readonly string $why)
    {
        parent::__construct('Held back: ' . $why);
    }
}
