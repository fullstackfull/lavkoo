<?php

namespace App\Services\Odoo\Data;

/** One record of the shop, or one line of it. `version` changes when, and only when, what is told to Odoo changes. */
final readonly class LocalRef
{
    public function __construct(public string $type, public string $id, public string $line = '', public string $version = '')
    {
    }
}
