<?php

namespace App\Services\Payments\PayPlans\Data;

use App\Services\Payments\Bnpl\Plans\ProviderPlan;
use App\Services\Payments\Bnpl\Plans\ProviderWidget;

/** One provider under a price. */
final readonly class PlanShown
{
    public function __construct(public string $gateway, public string $name, public ProviderPlan|ProviderWidget $what)
    {
    }
}
