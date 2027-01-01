<?php

namespace App\Services\Odoo\Data;

use App\Enums\Odoo\CapabilityState;
use App\Enums\Odoo\OdooDomain;

final readonly class Capability
{
    /**
     * @param string $direction `from_odoo` or `to_odoo`
     * @param string $of the model that is read, or the name of the write
     * @param string|null $reason a stable code
     */
    public function __construct(public OdooDomain $domain, public string $direction, public string $of, public CapabilityState $state, public ?string $reason = null)
    {
    }
}
