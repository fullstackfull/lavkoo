<?php

namespace App\Services\Customer;

use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The orders of one customer drawn on a line of time that ends today: a circle for each, as large as its sum is beside the largest one in the same money. Circles of one day
 * lie around each other like fruit on a twig, so that none covers another.
 */
final class OrdersOnALine
{
    public const WIDTH = 640;

    public const HEIGHT = 190;

    /** More of them would be a cloud. The list under the drawing has all. */
    public const MOST = 90;

    private const SHORTEST_DAYS = 90;

    private const GAP = 2.5;

    /**
     * @param Collection<int, Order> $orders
     * @return array{dots: list<array{order: Order, x: float, y: float, r: float, state: string}>, months: list<array{at: float, day: CarbonInterface}>, begins: CarbonInterface, isCut: bool}
     */
    public static function of(Collection $orders, bool $fromRightToLeft): array
    {
        $shown = $orders->sortBy([['created_at', 'asc'], ['id', 'asc']])->take(-self::MOST)->values();
        $begins = self::beginning(orders: $shown);
        $length = max(1, $begins->diffInSeconds(now()));
        $largest = $shown->groupBy(self::moneyOf(...))->map(static fn (Collection $alike): float => (float) $alike->max('order_amount'));
        $room = match (true) { $shown->count() <= 12 => 24, $shown->count() <= 40 => 17, default => 11 };

        $dots = [];
        foreach ($shown as $order) {
            $size = sqrt(max(0.0, (float) $order['order_amount']) / max(0.0001, $largest[self::moneyOf(order: $order)]));
            $radius = round(4 + ($room - 4) * min(1.0, $size), 1);
            $share = min(1.0, $begins->diffInSeconds(Carbon::parse($order['created_at'])) / $length);
            $dots[] = ['order' => $order, 'state' => self::stateOf(order: $order), ...self::placeOf(share: $fromRightToLeft ? 1 - $share : $share, radius: $radius, taken: $dots)];
        }

        return ['dots' => $dots, 'months' => self::months(begins: $begins, length: $length), 'begins' => $begins, 'isCut' => $orders->count() > self::MOST];
    }

    /** @param Collection<int, Order> $orders */
    private static function beginning(Collection $orders): CarbonInterface
    {
        $shortest = now()->subDays(self::SHORTEST_DAYS)->startOfDay();
        $first = $orders->isEmpty() ? $shortest : Carbon::parse($orders->first()['created_at'])->subDays(5)->startOfDay();

        return $first->lt($shortest) ? $first : $shortest;
    }

    private static function moneyOf(Order $order): string
    {
        return $order['currency_code'] . '|' . $order['currency_rate'];
    }

    private static function stateOf(Order $order): string
    {
        return match (true) {
            WhatACustomerBought::isLeft(order: $order) => 'left',
            $order['order_status'] === 'delivered' => 'arrived',
            default => 'open',
        };
    }

    /**
     * The free place that is nearest to where the day stands on the line, looked for on a spiral around it.
     *
     * @param list<array{x: float, y: float, r: float}> $taken
     * @return array{x: float, y: float, r: float}
     */
    private static function placeOf(float $share, float $radius, array $taken): array
    {
        $x = $radius + $share * (self::WIDTH - 2 * $radius);
        $y = self::HEIGHT / 2;

        for ($step = 0; $step < 1600; $step++) {
            $away = 4 * sqrt($step);
            $tryX = $x + $away * cos($step * 2.399963);
            $tryY = $y + $away * sin($step * 2.399963);
            $isInside = $tryX >= $radius && $tryX <= self::WIDTH - $radius && $tryY >= $radius && $tryY <= self::HEIGHT - $radius;

            if ($isInside && self::isFree(x: $tryX, y: $tryY, radius: $radius, taken: $taken)) {
                return ['x' => round($tryX, 1), 'y' => round($tryY, 1), 'r' => $radius];
            }
        }

        return ['x' => round($x, 1), 'y' => $y, 'r' => $radius];
    }

    /** @param list<array{x: float, y: float, r: float}> $taken */
    private static function isFree(float $x, float $y, float $radius, array $taken): bool
    {
        foreach ($taken as $other) {
            if (hypot($x - $other['x'], $y - $other['y']) < $radius + $other['r'] + self::GAP) {
                return false;
            }
        }

        return true;
    }

    /** @return list<array{at: float, day: CarbonInterface}> no more than eight months, however long the line is; none so near to today that the two words would touch */
    private static function months(CarbonInterface $begins, float|int $length): array
    {
        $day = $begins->copy()->addMonthNoOverflow()->startOfMonth();
        $step = max(1, (int) ceil($begins->diffInMonths(now()) / 7));
        $months = [];

        while ($day->lt(now())) {
            $at = round($begins->diffInSeconds($day) / $length * 100, 1);
            if ($at < 90) {
                $months[] = ['at' => $at, 'day' => $day->copy()];
            }
            $day = $day->copy()->addMonths($step);
        }

        return $months;
    }
}
