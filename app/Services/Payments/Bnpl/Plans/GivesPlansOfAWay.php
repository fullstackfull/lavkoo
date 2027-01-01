<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Services\Payments\Engine\Data\ChosenWay;

/**
 * A gateway that carries banks or companies that lend, and can say something of their plans before anybody pays. Registered by tag `payments.way_plans`
 * and asked for through {@see PlansOfAWay}. What {@see GivesPlans} says of silence and of dividing a price holds here too.
 */
interface GivesPlansOfAWay
{
    public function gateway(): string;

    public function asksTheProvider(): bool;

    /** @return list<ProviderPlan>|ProviderWidget|null null where it has nothing to say of this way */
    public function ofWay(PriceShown $price, ChosenWay $way): array|ProviderWidget|null;
}
