<?php

namespace App\Services\Payments\PayPlans\Data;

use App\Services\Payments\Bnpl\Plans\WidgetDemand;

/** What the contract of a provider demands and these settings do not do. */
final readonly class PlanRefusal
{
    /** @param string $words a translation key */
    public function __construct(public string $gateway, public string $place, public string $words, public WidgetDemand $demand)
    {
    }

    public function key(): string
    {
        return implode(' ', [$this->gateway, $this->place, $this->words]);
    }
}
