<?php

namespace App\Services\Analytics\Reporting;

use App\Services\Analytics\AnalyticsEvent;
use App\Services\Commerce\OrdersThatCount;
use App\Services\Marketplace\SellerMoney;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the people who bought come back, read from the orders themselves and in each currency by itself: how many bought a second time, how many days lay between two
 * purchases and what a customer is worth so far, by the month and by the source of their first purchase.
 *
 * A basket that several shops delivered is several orders and one purchase. An order that was cancelled, failed or came back is none. Whoever bought without an account
 * cannot be recognised the next time, so those purchases are only counted. The source is known of a first purchase whose visitor agreed to be measured, and as long as visits are kept.
 */
final class WhoBuysAgain
{
    private const KEPT_FOR_MINUTES = 10;

    public function __construct(
        private readonly TakingsByCurrency $takings,
        private readonly SellerMoney $money,
    ) {
    }

    /**
     * The currency with the most buyers first; in it the newest month and the source with the most buyers.
     *
     * @return array<string, array{total: array<string, mixed>, months: array<string, array<string, mixed>>, sources: array<string, array<string, mixed>>, without_an_account: int}>
     */
    public function inEachCurrency(): array
    {
        return Cache::remember('analytics_who_buys_again', now()->addMinutes(self::KEPT_FOR_MINUTES), fn (): array => $this->read());
    }

    private function read(): array
    {
        $sources = $this->sourcesOfOrders();
        $counted = [];

        foreach ($this->buyers() as [$code, $purchases]) {
            $times = array_column($purchases, 'at');
            sort($times);
            $first = array_reduce($purchases, static fn (?array $one, array $other): array => $one === null || $other['at'] < $one['at'] ? $other : $one);
            $source = array_values(array_intersect_key($sources, array_flip($first['orders'])))[0] ?? WhatEachWayEarned::NOT_MEASURED;
            $buyer = [
                'buyers' => 1,
                'again' => (int) (count($times) > 1),
                'purchases' => count($times),
                'spent' => array_sum(array_column($purchases, 'amount')),
                'days' => (end($times) - $times[0]) / 86400,
            ];

            $counted[$code]['total'] = self::with($counted[$code]['total'] ?? [], $buyer);
            $month = Carbon::createFromTimestamp($times[0], config('app.timezone'))->format('Y-m');
            $counted[$code]['months'][$month] = self::with($counted[$code]['months'][$month] ?? [], $buyer);
            $counted[$code]['sources'][$source] = self::with($counted[$code]['sources'][$source] ?? [], $buyer);
        }

        $withoutAnAccount = $this->purchasesWithoutAnAccount();

        foreach ($counted as $code => $of) {
            krsort($of['months']);
            uasort($of['sources'], static fn (array $one, array $other): int => $other['buyers'] <=> $one['buyers']);
            $figures = fn (array $sums): array => $this->figures(sums: $sums, code: $code);
            $counted[$code] = [
                'total' => $figures($of['total']),
                'months' => array_map($figures, $of['months']),
                'sources' => array_map($figures, $of['sources']),
                'without_an_account' => $withoutAnAccount[$code] ?? 0,
            ];
        }

        uasort($counted, static fn (array $one, array $other): int => $other['total']['buyers'] <=> $one['total']['buyers']);

        return $counted;
    }

    /** @return iterable<array{0: string, 1: array<string, array{at: int, amount: float, orders: list<int>}>}> each customer in each currency they bought in, with their purchases */
    private function buyers(): iterable
    {
        $orders = OrdersThatCount::kept(orders: DB::table('orders'))
            ->where('is_guest', 0)
            ->where('customer_id', '>', 0)
            ->orderBy('customer_id')
            ->select(['id', 'customer_id', 'currency_code', 'order_group_id', 'order_amount', 'created_at'])
            ->cursor();
        $customer = null;
        $bought = [];

        foreach ($orders as $order) {
            if ($customer !== $order->customer_id) {
                yield from self::each($bought);
                [$customer, $bought] = [$order->customer_id, []];
            }

            $code = $this->takings->codeOf(recorded: $order->currency_code);
            $purchase = self::purchaseOf($order);
            $sofar = $bought[$code][$purchase] ?? ['at' => PHP_INT_MAX, 'amount' => 0.0, 'orders' => []];
            $bought[$code][$purchase] = [
                'at' => min($sofar['at'], Carbon::parse($order->created_at)->getTimestamp()),
                'amount' => $sofar['amount'] + (float) $order->order_amount,
                'orders' => [...$sofar['orders'], (int) $order->id],
            ];
        }

        yield from self::each($bought);
    }

    /** @return iterable<array{0: string, 1: array<string, mixed>}> */
    private static function each(array $bought): iterable
    {
        foreach ($bought as $code => $purchases) {
            yield [(string) $code, $purchases];
        }
    }

    private static function purchaseOf(object $order): string
    {
        return in_array($order->order_group_id, [null, '', 'def-order-group'], true) ? 'order-' . $order->id : (string) $order->order_group_id;
    }

    /** @return array<string, int> currency code => how many purchases were made without an account */
    private function purchasesWithoutAnAccount(): array
    {
        $purchases = [];

        foreach (OrdersThatCount::kept(orders: DB::table('orders'))->where(static fn ($orders) => $orders->where('is_guest', 1)->orWhere('customer_id', '<=', 0)->orWhereNull('customer_id'))
            ->select(['id', 'currency_code', 'order_group_id'])->cursor() as $order) {
            $purchases[$this->takings->codeOf(recorded: $order->currency_code)][self::purchaseOf($order)] = true;
        }

        return array_map(count(...), $purchases);
    }

    /** @return array<int, string> order => the source of the visit it was placed in */
    private function sourcesOfOrders(): array
    {
        if (!Schema::hasTable('analytics_events') || !Schema::hasTable('analytics_sessions')) {
            return [];
        }

        return DB::table('analytics_events')
            ->join('analytics_sessions', 'analytics_sessions.id', '=', 'analytics_events.session_id')
            ->where('analytics_events.name', AnalyticsEvent::ORDER_PLACED)
            ->where('analytics_events.entity_type', 'order')
            ->pluck('analytics_sessions.source', 'analytics_events.entity_id')
            ->map(static fn (?string $source): string => trim((string) $source) === '' ? '(not set)' : $source)
            ->all();
    }

    /** @param array<string, int|float> $sofar */
    private static function with(array $sofar, array $buyer): array
    {
        foreach ($buyer as $figure => $value) {
            $sofar[$figure] = ($sofar[$figure] ?? 0) + $value;
        }

        return $sofar;
    }

    /** @return array{buyers: int, again: int, again_pct: float, purchases: int, days_between: float|null, spent: float, worth: float} */
    private function figures(array $sums, string $code): array
    {
        $returns = $sums['purchases'] - $sums['buyers'];

        return [
            'buyers' => $sums['buyers'],
            'again' => $sums['again'],
            'again_pct' => round(100 * $sums['again'] / $sums['buyers'], 1),
            'purchases' => $sums['purchases'],
            'days_between' => $returns > 0 ? round($sums['days'] / $returns, 1) : null,
            'spent' => $this->money->shown(amount: $sums['spent'], currency: $code),
            'worth' => $this->money->shown(amount: $sums['spent'] / $sums['buyers'], currency: $code),
        ];
    }
}
