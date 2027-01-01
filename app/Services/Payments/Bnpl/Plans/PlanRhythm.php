<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Enums\Bnpl\PlanUnit;
use InvalidArgumentException;

/** How far apart the later payments are, where the provider says so without naming days. */
final readonly class PlanRhythm
{
    public function __construct(public PlanUnit $unit, public int $count = 1)
    {
        if ($count < 1) {
            throw new InvalidArgumentException('The payments of a plan are at least one step apart.');
        }
    }
}
