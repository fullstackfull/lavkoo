<?php

namespace App\Services\Reports;

use App\Models\Order;
use App\Services\Admin\Reports\WhatThePlatformEarnedInBlocks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * How the orders of a report were paid: the six figures of the payment panel that stands beside its chart.
 *
 * Every report screen worked these out in a method of its own, and the copies differed in nothing but the orders they were taken over. Those orders
 * are what is handed in here, as one query that already carries the period, the seller or the customer, and the countries a member of staff is held
 * to. Each read below only adds to that query, so nothing it was narrowed by can be lost on the way to a figure.
 *
 * An order's payment method records how the FIRST payment arrived, and an order edited afterwards may have been paid more by another method or given
 * money back. So the first payments are four sums over the orders, and what was paid or returned later is read out of their edit history.
 *
 * IN WHICH MONEY. The six figures are one set, printed in the panel's own currency, until the decision {@see TotalsInCurrencyBlocks} carries out is
 * switched on; then they are one set per currency the orders were sold in. The currencies are those of the very orders handed in and not of a wider
 * read of the period, so no order can fall outside every block, and an edit's money is the money of the order it edits. Either way there are the
 * same five reads, and the sum of the blocks is what the ring beside the figures is still drawn from.
 */
final class HowTheOrdersWerePaid
{
    private const CASH_METHODS = ['cash', 'cash_on_delivery'];

    private const WALLET_METHOD = 'pay_by_wallet';

    private const OFFLINE_METHOD = 'offline_payment';

    /** The edit history names its methods differently from the order row, and any name it holds beside these is a gateway's. */
    private const FIGURE_AN_EDIT_IS_PAID_INTO = [
        'cash_on_delivery' => 'cash_payment',
        'wallet' => 'wallet_payment',
        'offline_payment' => 'offline_payment',
    ];

    /** In the order the total adds them, which the last digit of a sum of floats depends on. */
    private const NOTHING_PAID = ['cash_payment' => 0, 'wallet_payment' => 0, 'digital_payment' => 0, 'offline_payment' => 0];

    public function __construct(
        private readonly TotalsInCurrencyBlocks $totals,
        private readonly WhatThePlatformEarnedInBlocks $passes,
    ) {
    }

    /**
     * The panel: the sum the ring is drawn from, and the blocks its figures are printed in.
     *
     * @param Builder $orders the panel's own orders, already narrowed by everything the panel is narrowed by
     *
     * @return array{statistics: array<string, float|int|string>, statistics_blocks: list<array<string, mixed>>}
     */
    public function ofOrders(Builder $orders): array
    {
        $blocks = $this->totals->areKeptApartIn(table: 'orders')
            ? $this->figuresPerCurrency(orders: $orders)
            : [TotalsInCurrencyBlocks::block(statistics: $this->figures(orders: $orders))];

        return ['statistics' => $this->passes->summed(passes: $blocks), 'statistics_blocks' => $blocks];
    }

    /** @return array<string, float|int|string> the six figures over all of these orders at once */
    private function figures(Builder $orders): array
    {
        return $this->withWhatWasPaidLater(
            firstPayments: array_map(static fn (array $sum): mixed => $sum['orders']->sum($sum['column']), $this->firstPayments(orders: $orders)),
            orders: $this->ordersWithTheirEdits(orders: $orders),
        );
    }

    /** @return list<array<string, mixed>> the same six figures, once per currency */
    private function figuresPerCurrency(Builder $orders): array
    {
        $firstPayments = TotalsInCurrencyBlocks::sumsPerCurrency(sums: $this->firstPayments(orders: $orders));
        $blocks = [];

        foreach (TotalsInCurrencyBlocks::groupsOf(rows: $this->ordersWithTheirEdits(orders: $orders)) as $key => $sameCurrency) {
            $blocks[] = TotalsInCurrencyBlocks::block(
                statistics: $this->withWhatWasPaidLater(firstPayments: $firstPayments[$key]['statistics'] ?? [], orders: $sameCurrency['rows']),
                countedIn: $sameCurrency,
            );
        }

        return $blocks;
    }

    /** @return array<string, array{orders: Builder, column: string}> */
    private function firstPayments(Builder $orders): array
    {
        return array_map(static fn (Builder $paid): array => ['orders' => $paid, 'column' => 'init_order_amount'], [
            'digital_payment' => $orders->clone()->whereNotIn('payment_method', [...self::CASH_METHODS, self::WALLET_METHOD, self::OFFLINE_METHOD]),
            'cash_payment' => $orders->clone()->whereIn('payment_method', self::CASH_METHODS),
            'wallet_payment' => $orders->clone()->where('payment_method', self::WALLET_METHOD),
            'offline_payment' => $orders->clone()->where('payment_method', self::OFFLINE_METHOD),
        ]);
    }

    /** @return Collection<int, Order> */
    private function ordersWithTheirEdits(Builder $orders): Collection
    {
        return $orders->clone()->with(['orderEditHistory'])->get();
    }

    /**
     * @param array<string, float|int|string> $firstPayments
     * @param iterable<Order> $orders
     *
     * @return array<string, float|int|string>
     */
    private function withWhatWasPaidLater(array $firstPayments, iterable $orders): array
    {
        $first = array_replace(self::NOTHING_PAID, $firstPayments);
        $later = self::NOTHING_PAID;
        $returned = 0;

        foreach ($orders as $order) {
            foreach ($this->paidLaterOn(order: $order) as $figure => $edits) {
                $later[$figure] += $edits->sum('order_due_amount');
            }

            $returned += $order->orderEditHistory->where('order_return_payment_status', 'returned')->sum('order_return_amount');
        }

        return [
            'cash_payment' => $first['cash_payment'] + $later['cash_payment'],
            'wallet_payment' => $first['wallet_payment'] + $later['wallet_payment'],
            'offline_payment' => $first['offline_payment'] + $later['offline_payment'],
            'digital_payment' => $first['digital_payment'] + $later['digital_payment'],
            'total_payment' => (array_sum($first) + array_sum($later)) - $returned,
            'return_amount' => $returned,
        ];
    }

    /** @return Collection<string, Collection<int, object>> the order's paid edits, by the figure each belongs to */
    private function paidLaterOn(Order $order): Collection
    {
        return $order->orderEditHistory
            ->filter(static fn (object $edit): bool => $edit->order_due_payment_method != null && $edit->order_due_payment_status == 'paid')
            ->groupBy(static fn (object $edit): string => self::FIGURE_AN_EDIT_IS_PAID_INTO[$edit->order_due_payment_method] ?? 'digital_payment');
    }
}
