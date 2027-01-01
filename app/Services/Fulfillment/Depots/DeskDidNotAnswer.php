<?php

namespace App\Services\Fulfillment\Depots;

use RuntimeException;

/** A question to a shipping company that got no answer that can be read, or a refusal. What was known before stays as it is. */
class DeskDidNotAnswer extends RuntimeException
{
    public function __construct(string $message, public readonly bool $hasNoRight = false)
    {
        parent::__construct($message);
    }
}
