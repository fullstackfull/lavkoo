<?php

namespace Tests\Support\Payments;

use App\Services\Payments\Bnpl\Plans\DemandsItsWidget;
use App\Services\Payments\Bnpl\Plans\GivesPlans;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Bnpl\Plans\ProviderPlan;
use App\Services\Payments\Bnpl\Plans\ProviderWidget;
use App\Services\Payments\Bnpl\Plans\WidgetDemand;
use Closure;

/** A provider that does not exist and says of a price what a test wants it to say. */
final class FakePlans implements DemandsItsWidget, GivesPlans
{
    /** @var list<PriceShown> */
    public array $asked = [];

    /** @param Closure(PriceShown): (ProviderPlan|ProviderWidget|null) $says */
    public function __construct(private readonly string $gateway, private readonly Closure $says, private readonly bool $asksTheProvider = false, private readonly ?WidgetDemand $demand = null)
    {
    }

    public function gateway(): string
    {
        return $this->gateway;
    }

    public function asksTheProvider(): bool
    {
        return $this->asksTheProvider;
    }

    public function under(PriceShown $price): ProviderPlan|ProviderWidget|null
    {
        $this->asked[] = $price;

        return ($this->says)($price);
    }

    public function demandedIn(string $market): ?WidgetDemand
    {
        return $this->demand;
    }
}
