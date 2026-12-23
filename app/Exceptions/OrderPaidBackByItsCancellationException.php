<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A refund request was about to be marked paid on an order whose payment went back to the customer when it was cancelled (e:331).
 *
 * It is thrown inside the transaction that pays, after the request has been claimed, so that throwing it is what gives the claim back.
 */
final class OrderPaidBackByItsCancellationException extends RuntimeException
{
    public function __construct(int|string $orderId)
    {
        parent::__construct('A cancellation has already paid order ' . $orderId . ' back, so no refund request of it may be paid.');
    }
}
