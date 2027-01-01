<?php

namespace App\Services\Fulfillment\Decision\Data;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\HowFarDocumented;

final readonly class DocumentedOperation
{
    /**
     * @param list<string> $calls the names these requests have in `ExternalOperations`; empty while none is written
     * @param list<string> $services empty: every service of the company
     * @param list<string> $missing translation keys of what has to come from the company before it can be finished
     */
    public function __construct(
        public CarrierOperation $operation,
        public HowFarDocumented $state,
        public ?Evidence $evidence = null,
        public array $calls = [],
        public array $services = [],
        public array $missing = [],
    ) {
    }

    public function isFor(?string $service): bool
    {
        return $this->services === [] || ($service !== null && in_array($service, $this->services, true));
    }
}
