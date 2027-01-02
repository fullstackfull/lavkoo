<?php

namespace App\Services\Payments\Bnpl\Plans;

/**
 * What one pay-later provider lets a shop show under a price. Registered by tag `payments.plans`, asked for through {@see PlanSources}.
 *
 * It answers one of three things. A {@see ProviderPlan} is figures the provider itself gave. A {@see ProviderWidget} is the public inputs of the
 * provider's own widget, which draws figures this platform neither knows nor reads out of it. Null is nothing to show: a country, currency or amount its
 * documents do not prove, a public key that is missing, or no answer. Nothing here divides a price, and nothing here says that a customer will be accepted.
 *
 * It decides no eligibility: whoever asks has the account from `RoutesPayments::decide()` first, and asks only for a gateway that is offered there.
 */
interface GivesPlans
{
    public function gateway(): string;

    /** True where the answer is asked of the provider over the network: then never while a page is built, and kept for a short while by whoever asks. */
    public function asksTheProvider(): bool;

    /** Never throws for a provider that is down: that is null. */
    public function under(PriceShown $price): ProviderPlan|ProviderWidget|null;
}
