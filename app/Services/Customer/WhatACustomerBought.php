<?php

namespace App\Services\Customer;

use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The orders of one customer, read for a line of a list: how many, what they come to in each money they were sold in, and when they were placed. An order that was cancelled,
 * could not be delivered or came back is one they placed and not one they spent money on.
 */
final readonly class WhatACustomerBought
{
    public const LEFT = ['canceled', 'failed', 'returned'];

    /** How far back the line of time goes. */
    public const DAYS = 180;

    /**
     * @param list<string> $spent one sum for each money, the money of the latest order first
     * @param list<array{at: float, left: bool}> $beats where each order of the last {@see self::DAYS} days stands on the line, from 0 to 100
     */
    private function __construct(public int $count, public array $spent, public ?CarbonInterface $last, public array $beats)
    {
    }

    /** @param iterable<int, Order> $orders */
    public static function of(iterable $orders): self
    {
        $orders = Collection::make($orders)->sortByDesc('created_at')->values();
        $begins = now()->subDays(self::DAYS);
        $length = max(1, $begins->diffInSeconds(now()));

        return new self(
            count: $orders->count(),
            spent: self::sums(orders: $orders),
            last: $orders->isEmpty() ? null : Carbon::parse($orders->first()['created_at']),
            beats: $orders
                ->filter(static fn (Order $order): bool => Carbon::parse($order['created_at'])->gte($begins))
                ->map(static fn (Order $order): array => [
                    'at' => round(min(100, $begins->diffInSeconds(Carbon::parse($order['created_at'])) / $length * 100), 1),
                    'left' => self::isLeft(order: $order),
                ])->values()->all(),
        );
    }

    public static function isLeft(Order $order): bool
    {
        return in_array($order['order_status'], self::LEFT, true);
    }

    /**
     * Amounts are added only to amounts of the same money: the one each order is printed in.
     *
     * @param Collection<int, Order> $orders
     * @return list<string>
     */
    public static function sums(Collection $orders): array
    {
        return $orders->reject(self::isLeft(...))
            ->groupBy(static fn (Order $order): string => $order['currency_code'] . '|' . $order['currency_rate'])
            ->groupBy(static fn (Collection $ofOneMoney): string => orderCurrencyCode(order: $ofOneMoney->first()))
            ->map(static fn (Collection $printedAlike): string => orderMoney(order: $printedAlike->first()->first(), amount: $printedAlike->flatten(1)->sum('order_amount')))
            ->values()
            ->all();
    }
}
