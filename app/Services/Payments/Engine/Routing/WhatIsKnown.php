<?php

namespace App\Services\Payments\Engine\Routing;

use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAccountWay;
use App\Services\Payments\Engine\Data\GatewayAbility;
use App\Services\Payments\Engine\Settings\SettingsDocument;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** What was read once for one answer: who may collect for whom, and what was proved of each gateway, which is asked for only where a contract needs it. */
final class WhatIsKnown
{
    /** @var list<GatewayAbility>|null */
    private ?array $abilities = null;

    /** @var Collection<string, Collection<int, PaymentAccountWay>>|null by assignment */
    private ?Collection $ways = null;

    /**
     * @param list<int> $mandated accounts that may collect for the company that sells
     * @param Closure(): list<GatewayAbility> $ask
     * @param Closure(): Collection<int, PaymentAccountWay> $askWays
     */
    public function __construct(public readonly array $mandated, private readonly Closure $ask, private readonly Closure $askWays, public readonly DateTimeInterface $at)
    {
    }

    public function waysOf(PaymentAccountAssignment $assignment): WaysOfAnAssignment
    {
        $counted = $assignment->getAttributes()[AccountsOfAMarket::HOW_MANY_WAYS] ?? null;
        if ($counted !== null && (int) $counted === 0) {
            return new WaysOfAnAssignment(rows: []);
        }
        $name = static fn (Model $row): string => SettingsDocument::nameOf(row: $row->getAttributes(), key: SettingsDocument::ASSIGNMENT_KEY);
        $this->ways ??= ($this->askWays)()->groupBy($name);

        return new WaysOfAnAssignment(rows: $this->ways->get($name($assignment), []));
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
