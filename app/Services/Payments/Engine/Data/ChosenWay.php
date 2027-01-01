<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\PaymentMethodKind;

/**
 * What the customer pays with inside one gateway. `programme` is the bank, the company that lends or the network of outlets by our own name for it, the
 * same whichever gateway carries it; what a gateway calls it stays in its connector. `plan` is the plan as the provider numbers it, good only at the
 * account that gave it out. `integration` is the number of the account for this way, filled in by the server.
 */
final readonly class ChosenWay
{
    public function __construct(
        public PaymentMethodKind $kind,
        public ?string $programme = null,
        public ?string $plan = null,
        public ?string $integration = null,
    ) {
    }
}
