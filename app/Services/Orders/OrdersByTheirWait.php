<?php

namespace App\Services\Orders;

use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Models\Order;
use Illuminate\Support\Carbon;

/**
 * How long the orders of one stage have been waiting since they were placed, for the head of their list: the oldest in front. Only the four stages in which somebody
 * still has to do something are asked for. The groups are days of the calendar, because the list is narrowed by days as well.
 */
final class OrdersByTheirWait
{
    public const STAGES = ['pending', 'confirmed', 'processing', 'out_for_delivery'];

    /** group => [days since then at least, at most] */
    private const GROUPS = ['longer' => [8, null], 'week' => [3, 7], 'days' => [1, 2], 'today' => [0, 0]];

    public function __construct(private readonly OrderRepositoryInterface $orders)
    {
    }

    /**
     * @param array<string, mixed> $filters and @param array<string, mixed> $whereIn as the list was narrowed by them; the days it asks for do not count here
     * @return array<string, array{count: int, from: string, to: string}> nothing for a stage in which nothing waits
     */
    public function of(string $stage, array $filters = [], array $whereIn = [], ?string $searchValue = null): array
    {
        $oldest = in_array($stage, self::STAGES, true) ? Order::query()->where('order_status', $stage)->min('created_at') : null;
        if ($oldest === null) {
            return [];
        }

        $groups = [];
        foreach (self::GROUPS as $group => [$least, $most]) {
            $to = Carbon::today()->subDays($least);
            $from = $most === null ? Carbon::parse($oldest)->startOfDay()->min($to) : Carbon::today()->subDays($most);
            $days = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
            $counts = $this->orders->getStatusCounts(filters: ['date_type' => 'custom_date'] + $days + $filters, whereIn: $whereIn, searchValue: $searchValue);
            $groups[$group] = ['count' => (int) ($counts[$stage] ?? 0)] + $days;
        }

        return array_sum(array_column($groups, 'count')) > 0 ? $groups : [];
    }
}
