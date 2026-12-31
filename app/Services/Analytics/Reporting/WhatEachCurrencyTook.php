<?php

namespace App\Services\Analytics\Reporting;

use App\Services\Analytics\AnalyticsEvent;
use App\Services\Analytics\Support\AnalyticsPolicy;
use App\Services\Marketplace\SellerMoney;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What was taken in each currency, day by day, and in the period before. The days come from what was rolled up; today, whose rollup is still short, from its orders. Nothing is
 * ever added from one currency to another.
 */
final class WhatEachCurrencyTook
{
    public function __construct(
        private readonly RealTraffic $traffic,
        private readonly TakingsByCurrency $takings,
        private readonly SellerMoney $money,
        private readonly AnalyticsPolicy $policy,
    ) {
    }

    /** @return array<string, array{revenue: float, before: float, orders: int|null, lost: float|null, days: list<float>}> no orders and nothing lost where the window reaches back further than their events are kept */
    public function in(Window $window): array
    {
        $dates = array_flip($window->dates());
        $quiet = array_fill(0, count($dates), 0.0);
        $took = [];

        foreach ($this->daysOf(from: $window->fromDate(), to: $window->toDate()) as $date => $byCurrency) {
            foreach ($byCurrency as $code => $revenue) {
                $took[$code]['days'] ??= $quiet;
                $took[$code]['days'][$dates[$date]] = $revenue;
            }
        }

        $before = $this->takings->ofDays($this->rolledUp(from: $window->previousFromDate(), to: $window->previousToDate()));
        $orders = $this->ordersOf($window);
        $lost = $this->lostIn($window);

        foreach (array_unique([...array_keys($took), ...array_keys(array_filter($before))]) as $code) {
            $days = $took[$code]['days'] ?? $quiet;
            $took[$code] = [
                'revenue' => $this->money->shown(amount: array_sum($days), currency: $code),
                'before' => $before[$code] ?? 0.0,
                'orders' => $orders[$code] ?? 0,
                'lost' => $lost[$code] ?? 0.0,
                'days' => $days,
            ];
        }

        uasort($took, static fn (array $one, array $other): int => $other['orders'] <=> $one['orders']);

        return $window->days <= $this->policy->retentionDays(kind: 'event_days') ? $took : array_map(static fn (array $till): array => ['orders' => null, 'lost' => null] + $till, $took);
    }

    /** @return array<string, array<string, float>> */
    private function daysOf(string $from, string $to): array
    {
        $today = Carbon::today()->toDateString();
        $days = $this->takings->byDay($this->rolledUp(from: $from, to: $to));

        if ($from <= $today && $today <= $to) {
            $days[$today] = $this->takings->ofOrders($this->traffic->events(from: Carbon::today()->startOfDay(), to: Carbon::today()->endOfDay()));
        }

        return $days;
    }

    /** @return array<string, int> how many orders were in each currency, while their events are kept */
    private function ordersOf(Window $window): array
    {
        return $this->traffic->eventsOf($window)
            ->where('name', AnalyticsEvent::ORDER_PLACED)
            ->selectRaw('currency code, COUNT(*) orders')
            ->groupBy('currency')
            ->get()
            ->groupBy(fn (object $row): string => $this->takings->codeOf(recorded: $row->code))
            ->map(static fn (Collection $rows): int => (int) $rows->sum('orders'))
            ->all();
    }

    /** @return array<string, float> what the orders that were cancelled, returned or failed in this time were worth, each order once */
    private function lostIn(Window $window): array
    {
        return $this->traffic->eventsOf($window)
            ->whereIn('name', AnalyticsEvent::LOST_ORDERS)
            ->selectRaw('entity_id, currency code, MAX(value) revenue')
            ->groupBy('entity_id', 'currency')
            ->get()
            ->groupBy(fn (object $row): string => $this->takings->codeOf(recorded: $row->code))
            ->map(fn (Collection $rows, string $code): float => $this->money->shown(amount: (float) $rows->sum('revenue'), currency: $code))
            ->all();
    }

    private function rolledUp(string $from, string $to): \Illuminate\Database\Query\Builder
    {
        return $this->traffic->connection()->table('analytics_daily')->whereBetween('date', [$from, $to]);
    }
}
