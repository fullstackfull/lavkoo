<?php

namespace App\Services\Payments\PayPlans\Data;

/** The settings of one market that are in force, and the number of their version, 0 before the first. */
final readonly class PublishedPlanSettings
{
    public function __construct(public int $number, public PlanSettings $content)
    {
    }
}
