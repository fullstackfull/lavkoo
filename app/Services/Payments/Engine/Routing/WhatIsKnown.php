<?php

namespace App\Services\Payments\Engine\Routing;

use App\Services\Payments\Engine\Data\GatewayAbility;
use Closure;
use DateTimeInterface;

/** What was read once for one answer: who may collect for whom, and what was proved of each gateway, which is asked for only where a contract needs it. */
final class WhatIsKnown
{
    /** @var list<GatewayAbility>|null */
    private ?array $abilities = null;

    /**
     * @param list<int> $mandated accounts that may collect for the company that sells
     * @param Closure(): list<GatewayAbility> $ask
     */
    public function __construct(public readonly array $mandated, private readonly Closure $ask, public readonly DateTimeInterface $at)
    {
    }

    public function abilityOf(string $gateway, string $country, ?string $region): ?GatewayAbility
    {
        foreach ($this->abilities ??= ($this->ask)() as $ability) {
            if ($ability->isOf(gateway: $gateway, country: $country, region: $region)) {
                return $ability;
            }
        }

        return null;
    }
}
