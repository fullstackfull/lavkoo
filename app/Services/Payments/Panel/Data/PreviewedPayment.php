<?php

namespace App\Services\Payments\Panel\Data;

use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingDecision;

/** What a customer would be offered, and what it would cost the shop as far as anybody knows. */
final readonly class PreviewedPayment
{
    /** @param array<string, array{fee: ?string, net: ?string, currency: ?string}> $costs by the name of the offer */
    public function __construct(public PaymentContext $context, public RoutingDecision $decision, public array $costs)
    {
    }
}
