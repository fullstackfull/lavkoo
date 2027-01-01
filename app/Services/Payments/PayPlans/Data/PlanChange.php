<?php

namespace App\Services\Payments\PayPlans\Data;

/** One thing that is different between two settings of a market. Without a gateway it is the order of all of them. */
final readonly class PlanChange
{
    public function __construct(public ?string $gateway, public string $field, public mixed $from, public mixed $to)
    {
    }
}
