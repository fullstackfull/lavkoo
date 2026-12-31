<?php

namespace App\Services\Odoo\Engine;

use RuntimeException;

/** Odoo was not read, or not to its end. `reason` is a stable code for a person and a translation; it never carries the words of the server. */
final class OdooStoppedHere extends RuntimeException
{
    public function __construct(public readonly string $reason, string $detail = '')
    {
        parent::__construct(trim('Odoo: ' . $reason . ' ' . $detail));
    }
}
