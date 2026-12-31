<?php

namespace App\Services\DeliverySyria;

use App\Models\DeliverySyriaParcel;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;

/**
 * The orders the courier has done with and the shop has not: a report that would move money or stock changes no order by itself ({@see DeliverySyriaStatus}),
 * so it waits on the list of the orders until a person says yes to it.
 */
final class FinishedByTheCourier
{
    /** What the list is asked for by, and the status of the order that says yes to it. */
    private const REPORTS = ['delivered' => DeliverySyriaStatus::DELIVERED, 'canceled' => DeliverySyriaStatus::CANCELED];

    private const CLOSED = ['delivered', 'canceled', 'returned', 'failed'];

    /** @param Builder<Order> $orders */
    public static function narrow(Builder $orders, string $report): Builder
    {
        return $orders->whereNotIn('order_status', self::CLOSED)->whereIn(
            'id',
            DeliverySyriaParcel::query()->where('courier_status', self::REPORTS[$report])->select('order_id'),
        );
    }

    public static function asked(mixed $report): ?string
    {
        return is_string($report) && isset(self::REPORTS[$report]) && self::isInUse() ? $report : null;
    }

    /** @return array<string, int> how many wait of each report; those nobody waits for are left out */
    public static function waiting(): array
    {
        return self::isInUse()
            ? array_filter(array_map(static fn (string $report): int => self::narrow(orders: Order::query(), report: $report)->count(), array_combine($reports = array_keys(self::REPORTS), $reports)))
            : [];
    }

    private static function isInUse(): bool
    {
        return (bool) (getWebConfig(name: 'delivery_syria')['status'] ?? false);
    }
}
