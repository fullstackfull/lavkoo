<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown inside a sale's transaction when its Idempotency-Key is held already. The answer is the order that key placed, or a refusal when the shop
 * wrote that sale off and there is no order; either way nothing is stocked, debited or written again.
 */
class PosSaleReplayedException extends RuntimeException
{
    public function __construct(public readonly ?int $orderId)
    {
        parent::__construct($orderId === null ? 'The shop wrote this sale off.' : "The sale was already placed as order #{$orderId}.");
    }
}
