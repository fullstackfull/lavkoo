<?php

namespace App\Services\Payments\Bnpl\Plans;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Container\Attributes\Tag;

/** Which provider can say something under a price. A gateway without a source has nothing to show, and its payment goes on without it. */
#[Singleton]
final class PlanSources
{
    /** @var array<string, GivesPlans>|null */
    private ?array $byGateway = null;

    /** @param iterable<GivesPlans> $sources */
    public function __construct(#[Tag('payments.plans')] private readonly iterable $sources)
    {
    }

    public function of(string $gateway): ?GivesPlans
    {
        return $this->all()[$gateway] ?? null;
    }

    /** @return array<string, GivesPlans> by gateway */
    public function all(): array
    {
        if ($this->byGateway === null) {
            $this->byGateway = [];
            foreach ($this->sources as $source) {
                $this->byGateway[$source->gateway()] = $source;
            }
        }

        return $this->byGateway;
    }
}
