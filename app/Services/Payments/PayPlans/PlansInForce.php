<?php

namespace App\Services\Payments\PayPlans;

use App\Contracts\Repositories\PayPlanSettingsRepositoryInterface;
use App\Services\Payments\PayPlans\Data\PlanSettings;
use App\Services\Payments\PayPlans\Data\PublishedPlanSettings;

/** The published settings as they stand this moment. They are asked for every time, so what is published counts at once. */
final readonly class PlansInForce
{
    public function __construct(private PayPlanSettingsRepositoryInterface $settings)
    {
    }

    public function of(string $market): PublishedPlanSettings
    {
        $newest = $this->settings->newest(market: $market);

        return new PublishedPlanSettings(number: (int) $newest?->number, content: PlanSettings::fromArray($newest?->content));
    }
}
