<?php

namespace App\Services\Payments\PayPlans\Data;

use App\Services\Payments\Bnpl\Plans\ProviderPlan;
use App\Services\Payments\Bnpl\Plans\ProviderWidget;

/** One company or one bank under a price, whoever carries it. With neither a plan nor a widget its figures are seen only when paying. */
final readonly class PlanShown
{
    /** @param list<ProviderPlan> $plans those that differ, each from the account that gave it out */
    public function __construct(public WhoLends $who, public string $name, public array $plans = [], public ?ProviderWidget $widget = null)
    {
    }

    public function isSeenOnlyWhenPaying(): bool
    {
        return $this->plans === [] && $this->widget === null;
    }
}
