<?php

namespace App\Services\Payments\Panel;

use App\Services\Payments\NameOfAGateway;
use App\Services\Payments\Panel\Data\SettingChange;
use App\Services\Payments\PayPlans\Data\PlanChange;
use App\Services\Payments\PayPlans\Desk\PlanDesk;
use App\Services\Payments\PayPlans\Desk\WordsOfThePlans;
use Illuminate\Http\Request;

/** What of a change of paying is put before the person who approves it. A draft is seen by the one who wrote it alone, so its lines travel with the request. */
final readonly class WhatASecondPersonReads
{
    private const SETTINGS = 'admin.payments.gateways.draft.publish';

    private const PLANS = 'admin.payments.plans.draft.publish';

    private const MOVES = ['admin.payments.gateways.move.do', 'admin.payments.gateways.move.back'];

    public function __construct(
        private SettingsDesk $settings,
        private WordsOfAChange $wordsOfSettings,
        private PlanDesk $plans,
        private WordsOfThePlans $wordsOfPlans,
        private MarketsOfTheShop $markets,
    ) {
    }

    /** @return array<string, string> nothing for a page that publishes no draft */
    public function of(Request $request): array
    {
        $said = match (true) {
            $request->routeIs(self::SETTINGS) => array_map(fn (SettingChange $change): array => $this->wordsOfSettings->of(change: $change), $this->settings->draft()->changes),
            $request->routeIs(self::PLANS) => array_map(fn (PlanChange $change): array => $this->wordsOfPlans->of(change: $change), $this->changesOfThePlans(market: $this->countryOf(request: $request))),
            default => [],
        };

        return $said === [] ? [] : ['what_will_change' => implode("\n", array_map(self::line(...), $said))];
    }

    /** The one market a change is made in, as its page reads it. A draft of the settings may be of many, and belongs to none. */
    public function countryOf(Request $request): ?string
    {
        if (!$request->routeIs(self::PLANS, ...self::MOVES)) {
            return null;
        }
        $named = $request->input('market');

        return (is_string($named) && $named !== '' ? $this->markets->find(market: $named) : $this->markets->chosen(market: null))?->key;
    }

    public function gatewayOf(Request $request): ?string
    {
        return $request->routeIs(...self::MOVES) ? NameOfAGateway::shown(key: (string) $request->route('gateway')) : null;
    }

    /** @return list<PlanChange> */
    private function changesOfThePlans(?string $market): array
    {
        return $market === null ? [] : $this->plans->draft(market: $this->markets->all()[$market])->changes;
    }

    /** @param array{what: string, field: string, from: string, to: string} $said */
    private static function line(array $said): string
    {
        return $said['what'] . ($said['field'] === '' ? '' : " ({$said['field']})") . ": {$said['from']} → {$said['to']}";
    }
}
