<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingDecision;
use App\Services\Payments\Engine\Data\RoutingOffer;

/**
 * What a checkout shows. A gateway whose account is divided into ways stands here as those ways, and a programme several accounts carry stands here once,
 * with the one account that would take the money. Every other gateway stands as {@see RoutesPayments::decide()} answers it.
 */
interface ListsWaysToPay
{
    /** @param PaymentContext $context without a way */
    public function list(PaymentContext $context): RoutingDecision;

    /**
     * The same by a document that is not in force.
     *
     * @param array<string, mixed> $document
     */
    public function listWith(array $document, PaymentContext $context): RoutingDecision;

    /** What the customer chose by {@see RoutingOffer::name()}, decided again now. Null where it is not offered. */
    public function find(PaymentContext $context, string $name): ?RoutingOffer;
}
