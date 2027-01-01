<?php

namespace App\Services\Fulfillment\Decision\Data;

use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowFarDocumented;

final readonly class DocumentedRole
{
    /**
     * @param list<string> $services empty: every service of the company
     * @param list<string> $missing translation keys of what has to come from the company
     */
    public function __construct(
        public CarrierRole $role,
        public HowFarDocumented $state,
        public ?Evidence $evidence = null,
        public array $services = [],
        public array $missing = [],
    ) {
    }

    public function isFor(?string $service): bool
    {
        return $this->services === [] || ($service !== null && in_array($service, $this->services, true));
    }
}
