<?php

namespace App\Services\Reports;

use App\Services\Dashboard\DashboardPeriod;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the orders of a report came to over its period, with the period before beside it: a line for each currency they were sold in, and never one
 * line for several. The report hands over its own orders, already narrowed to who reads it.
 */
final class WhatWasSoldOverTime
{
    public function __construct(private readonly TotalsInCurrencyBlocks $totals)
    {
    }

    /**
     * @param Closure(ReportWindow): Builder $orders the orders of the report that were placed in a window
     * @return array{period: array, blocks: array<string, array{values: list<float|null>, before: list<float|null>, orders: list<int|null>, orders_before: list<int|null>, text: string}>}
     */
    public function of(Closure $orders, DashboardPeriod $period, string $column = 'order_amount'): array
    {
        $before = $period->before();
        $sold = $this->byCurrency(rows: $this->sold(orders: $orders($period->window), period: $period, column: $column));
        $soldBefore = $before === null ? [] : $this->byCurrency(rows: $this->sold(orders: $orders($before->window), period: $before, column: $column));
        $blocks = [];

        foreach ($sold + $soldBefore as $key => $countedIn) {
            $rows = $sold[$key]['rows'] ?? [];
            $rowsBefore = $soldBefore[$key]['rows'] ?? [];
            $blocks[MoneyOnThePage::keyOf(countedIn: $countedIn)] = [
                'values' => self::inTheirMoney(line: $period->line(rows: $rows, column: 'amount'), countedIn: $countedIn),
                'before' => $before === null || $rowsBefore === [] ? [] : self::inTheirMoney(line: $before->line(rows: $rowsBefore, column: 'amount'), countedIn: $countedIn),
                'orders' => $period->line(rows: $rows, column: 'placed'),
                'orders_before' => $before === null || $rowsBefore === [] ? [] : $before->line(rows: $rowsBefore, column: 'placed'),
                'text' => orderMoney(order: $countedIn, amount: collect($rows)->sum('amount')),
            ];
        }

        return ['period' => $period->described(), 'blocks' => $blocks];
    }

    /**
     * The same drawing from orders that were already read, for a sum the database cannot add up. The period before is not read for it.
     *
     * @param iterable<object> $orders
     * @param Closure(object): float $amountOf what each of them counts for
     */
    public function ofRead(iterable $orders, DashboardPeriod $period, Closure $amountOf): array
    {
        $groups = $this->totals->areKeptApartIn(table: 'orders') ? TotalsInCurrencyBlocks::groupsOf(rows: $orders) : [['currency_code' => null, 'currency_rate' => null, 'rows' => $orders]];
        $blocks = [];

        foreach ($groups as $countedIn) {
            $rows = collect($countedIn['rows'])->map(static fn (object $order): array => [
                'moment' => $period->momentOf(at: Carbon::parse($order->created_at)), 'amount' => $amountOf($order), 'placed' => 1,
            ]);
            $blocks[MoneyOnThePage::keyOf(countedIn: $countedIn)] = [
                'values' => self::inTheirMoney(line: $period->line(rows: $rows, column: 'amount'), countedIn: $countedIn),
                'before' => [],
                'orders' => $period->line(rows: $rows, column: 'placed'),
                'orders_before' => [],
                'text' => orderMoney(order: $countedIn, amount: $rows->sum('amount')),
            ];
        }

        return ['period' => [...$period->described(), 'before' => null], 'blocks' => $blocks];
    }

    private function sold(Builder $orders, DashboardPeriod $period, string $column): Collection
    {
        $moment = "DATE_FORMAT(orders.created_at, '" . $period->momentInSql() . "')";
        $sum = $orders->selectRaw("{$moment} as moment, SUM(orders.{$column}) as amount, COUNT(*) as placed")->groupBy(DB::raw($moment));

        return ($this->totals->areKeptApartIn(table: 'orders') ? TotalsInCurrencyBlocks::perCurrency(query: $sum, table: 'orders') : $sum)->toBase()->get();
    }

    private function byCurrency(Collection $rows): array
    {
        return $rows->isEmpty() ? [] : TotalsInCurrencyBlocks::groupsOf(rows: $rows);
    }

    /** @return list<float|null> */
    private static function inTheirMoney(array $line, array $countedIn): array
    {
        return array_map(static fn (?float $amount): ?float => $amount === null ? null : (float) orderAmount(order: $countedIn, amount: $amount), $line);
    }
}
