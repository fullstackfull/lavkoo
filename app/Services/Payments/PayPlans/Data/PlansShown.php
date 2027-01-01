<?php

namespace App\Services\Payments\PayPlans\Data;

/** Everything that stands under one price. `waiting` are the companies, by their key, whose provider has to be asked first, each in a request of its own. */
final readonly class PlansShown
{
    /**
     * @param list<PlanShown> $plans
     * @param list<string> $waiting
     * @param list<string> $order every company above in the order they are shown, also those that are waited for, and the banks after them
     */
    public function __construct(public PriceAsked $asked, public int $version, public array $plans, public array $waiting, public array $order)
    {
    }

    public function isEmpty(): bool
    {
        return $this->plans === [] && $this->waiting === [];
    }
}
