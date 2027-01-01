<?php

namespace App\Services\Payments\PayPlans\Desk;

use App\Services\Payments\Panel\Data\MarketCard;
use App\Services\Payments\PayPlans\Data\PlanRefusal;
use App\Services\Payments\PayPlans\Data\PlanSettings;
use App\Services\Payments\PayPlans\WhatNarrows;

/** Where a contract demands the general widget of a provider, its gateway takes payments and the settings hide or narrow it. */
final readonly class PlanGuard
{
    public const UNDECIDED = 'pay_plan_its_contract_demands_it_and_nobody_decided';

    public function __construct(private WhoPaysLater $gateways, private WhatNarrows $narrows)
    {
    }

    /** @return list<PlanRefusal> */
    public function refusalsOf(PlanSettings $settings, MarketCard $market): array
    {
        $refusals = [];
        $paying = $this->gateways->payingIn(market: $market);
        foreach (array_keys($this->gateways->all()) as $gateway) {
            $demand = $this->gateways->demandOf(gateway: $gateway, market: $market->key);
            if ($demand === null || !in_array($gateway, $paying, true)) {
                continue;
            }
            foreach (array_filter(PlanSettings::PLACES, $demand->isFor(...)) as $place) {
                $words = match (true) {
                    !$settings->isDecided(gateway: $gateway) => self::UNDECIDED,
                    !$settings->shows(gateway: $gateway, place: $place) => 'pay_plan_its_contract_demands_it_so_it_cannot_be_hidden',
                    $this->narrows->isNarrowed(settings: $settings, gateway: $gateway) => 'pay_plan_its_contract_demands_it_so_it_cannot_be_narrowed',
                    default => null,
                };
                if ($words !== null) {
                    $refusals[] = new PlanRefusal(gateway: $gateway, place: $place, words: $words, demand: $demand);
                }
            }
        }

        return $refusals;
    }

    /**
     * What publishing would newly get wrong. What is wrong in force already keeps nobody from changing something else.
     *
     * @return list<PlanRefusal>
     */
    public function newRefusals(PlanSettings $before, PlanSettings $after, MarketCard $market): array
    {
        $already = array_map(static fn (PlanRefusal $one): string => $one->key(), $this->refusalsOf(settings: $before, market: $market));

        return array_values(array_filter(
            $this->refusalsOf(settings: $after, market: $market),
            static fn (PlanRefusal $one): bool => $one->words !== self::UNDECIDED && !in_array($one->key(), $already, true),
        ));
    }
}
