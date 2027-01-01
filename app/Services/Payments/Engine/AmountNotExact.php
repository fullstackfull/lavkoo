<?php

namespace App\Services\Payments\Engine;

use RuntimeException;

/** The provider has no unit for this amount. The customer is offered another way to pay; the amount is not changed. */
final class AmountNotExact extends RuntimeException
{
    public function __construct(public readonly string $amount, public readonly string $currency)
    {
        parent::__construct(sprintf('The provider cannot be asked for exactly %s %s.', $amount, $currency));
    }
}
