<?php

namespace App\Services\Odoo\Data;

use App\Enums\Odoo\OdooDomain;

/** One write there is: its name, and the only model and method it stands for. */
final readonly class OdooOperation
{
    /** @param bool $hasOwnSwitch it stays closed when its domain is opened, until it is opened by its own name: posting an invoice, recording a payment */
    public function __construct(
        public string $name,
        public OdooDomain $domain,
        public string $model,
        public string $method,
        public bool $hasOwnSwitch = false,
    ) {
    }
}
