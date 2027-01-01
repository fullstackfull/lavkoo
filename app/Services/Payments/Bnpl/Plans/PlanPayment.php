<?php

namespace App\Services\Payments\Bnpl\Plans;

use DateTimeImmutable;

/** One payment of a plan. `dueOn` is null where the provider names no day, and then no day and no "monthly" is shown. */
final readonly class PlanPayment
{
    public function __construct(public string $amount, public ?DateTimeImmutable $dueOn = null)
    {
    }
}
