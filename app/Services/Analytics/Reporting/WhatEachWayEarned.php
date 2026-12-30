<?php

namespace App\Services\Analytics\Reporting;

use App\Services\Analytics\AnalyticsEvent;
use App\Services\Marketplace\SellerMoney;
use InvalidArgumentException;

/**
 * What the visits of each source, medium or campaign bought, in each currency by itself. The rolled-up days keep one figure per source, which is no amount once a
 * second currency has come in; the orders themselves still know theirs, for as long as the events are kept.
 */
final class WhatEachWayEarned
{
    public const WAYS = ['source', 'medium', 'campaign', 'campaign_id'];

    private const WITHOUT_ONE = '(not set)';

    /** What was sold to visitors who did not agree to be measured: it is in the totals, and nobody knows which way it came. */
    public const NOT_MEASURED = '(not measured)';

    public function __construct(
        private readonly RealTraffic $traffic,
        private readonly TakingsByCurrency $takings,
        private readonly SellerMoney $money,
    ) {
    }

    /** @return array<string, array<string, array{orders: int, revenue: float}>> way => currency => what was taken, the way with the most orders first */
    public function by(string $way, Window $window): array
    {
        if (!in_array($way, self::WAYS, true)) {
            throw new InvalidArgumentException($way);
        }

        $rows = $this->traffic->eventsOf($window)
            ->leftJoin('analytics_sessions', 'analytics_sessions.id', '=', 'analytics_events.session_id')
            ->where('analytics_events.name', AnalyticsEvent::ORDER_PLACED)
            ->when($way === 'campaign_id', static fn ($orders) => $orders->whereNotNull('analytics_sessions.campaign_id'))
            ->selectRaw("analytics_sessions.{$way} way, analytics_sessions.id IS NULL is_not_measured, analytics_events.currency code, COUNT(*) orders, COALESCE(SUM(analytics_events.value), 0) revenue")
            ->groupBy('analytics_sessions.' . $way, 'analytics_events.currency')
            ->groupByRaw('analytics_sessions.id IS NULL')
            ->get();
        $earned = [];

        foreach ($rows as $row) {
            $code = $this->takings->codeOf(recorded: $row->code);
            $key = match (true) {
                (bool) $row->is_not_measured => self::NOT_MEASURED,
                trim((string) $row->way) === '' => self::WITHOUT_ONE,
                default => (string) $row->way,
            };
            $sofar = $earned[$key][$code] ?? ['orders' => 0, 'revenue' => 0.0];
            $earned[$key][$code] = [
                'orders' => $sofar['orders'] + (int) $row->orders,
                'revenue' => $this->money->shown(amount: $sofar['revenue'] + (float) $row->revenue, currency: $code),
            ];
        }

        array_walk($earned, static fn (array &$byCurrency): bool => ksort($byCurrency));
        uasort($earned, static fn (array $one, array $other): int => array_sum(array_column($other, 'orders')) <=> array_sum(array_column($one, 'orders')));

        return $earned;
    }
}
