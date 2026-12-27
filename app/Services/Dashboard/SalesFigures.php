<?php

namespace App\Services\Dashboard;

use App\Contracts\Repositories\SalesFiguresRepositoryInterface;
use App\Services\Reports\TotalsInCurrencyBlocks;
use App\Services\SellerCenter\Revenue;
use Illuminate\Support\Collection;

/**
 * What a period sold, when, and by which way it came in: the figures the dashboard counts up and draws.
 *
 * Money of two currencies is never added: every currency is a block of its own with its total, the total of the period before it and its line.
 */
final class SalesFigures
{
    /** The road of an order in the order it goes along it, and then the ways it leaves that road. */
    public const STAGES = ['pending', 'confirmed', 'processing', 'out_for_delivery', 'delivered', 'returned', 'canceled', 'failed'];

    public const FROM_THE_STOREFRONT = 'storefront';

    public const FROM_THE_TILL = 'pos';

    public function __construct(
        private readonly SalesFiguresRepositoryInterface $figures,
        private readonly FiguresInMoney                  $money,
    )
    {
    }

    /**
     * `sales` is what the paid orders come to, and `shares` how the money that was handed out for delivered orders was shared between the house, the
     * vendors and the commission of the platform.
     *
     * @return array{orders: array<string, mixed>, sales: list<array<string, mixed>>, shares: list<array<string, mixed>>}
     */
    public function of(DashboardPeriod $period): array
    {
        $before = $period->before();
        $sold = $this->figures->getSalesPerMoment(period: $period);
        $soldBefore = $before === null ? collect() : $this->figures->getSalesPerMoment(period: $before);

        return [
            'orders' => $this->ordersOf(sold: $sold, soldBefore: $soldBefore, period: $period, before: $before),
            'sales' => $this->salesOf(sold: $sold, soldBefore: $soldBefore, period: $period, before: $before),
            'shares' => $this->sharesOf(period: $period),
        ];
    }

    /** @return array<string, int> how many orders of the period stand at each stage */
    public function stagesOf(DashboardPeriod $period): array
    {
        $placed = $this->figures->getOrdersPerStage(period: $period);

        return array_combine(self::STAGES, array_map(static fn (string $stage): int => (int) $placed->get($stage, 0), self::STAGES));
    }

    /** @return list<list<int>> seven days from Sunday, each with its twenty-four hours */
    public function hoursOf(DashboardPeriod $period): array
    {
        $hours = array_fill(0, 7, array_fill(0, 24, 0));

        foreach ($this->figures->getOrdersPerWeekdayAndHour(period: $period) as $cell) {
            $hours[(int) $cell->weekday - 1][(int) $cell->hour] = (int) $cell->placed;
        }

        return $hours;
    }

    /** @return array<string, int> how many orders came in by each way, the busiest first: the storefront, the till, or the name of the channel */
    public function sourcesOf(DashboardPeriod $period): array
    {
        return $this->figures->getOrdersPerSource(period: $period)
            ->groupBy(static fn (object $row): string => match (true) {
                $row->order_type === 'POS' => self::FROM_THE_TILL,
                filled($row->sales_channel ?? null) => (string) $row->sales_channel,
                default => self::FROM_THE_STOREFRONT,
            })
            ->map(static fn (Collection $rows): int => (int) $rows->sum('placed'))
            ->sortDesc()
            ->all();
    }

    private function ordersOf(Collection $sold, Collection $soldBefore, DashboardPeriod $period, ?DashboardPeriod $before): array
    {
        return [
            'value' => (int) $sold->sum('placed'),
            'paid' => (int) $sold->sum('paid'),
            'before' => $before === null ? null : (int) $soldBefore->sum('placed'),
            'change' => $before === null ? null : Revenue::change(current: (float) $sold->sum('placed'), previous: (float) $soldBefore->sum('placed')),
            'series' => self::line(rows: $sold, column: 'placed', period: $period),
            'series_before' => $before === null ? [] : self::line(rows: $soldBefore, column: 'placed', period: $before),
        ];
    }

    private function salesOf(Collection $sold, Collection $soldBefore, DashboardPeriod $period, ?DashboardPeriod $before): array
    {
        $groups = self::groupsOf(rows: $sold);
        $groupsBefore = self::groupsOf(rows: $soldBefore);
        $portions = [];

        foreach ($groups + $groupsBefore as $key => $countedIn) {
            $rows = collect($groups[$key]['rows'] ?? []);
            $rowsBefore = collect($groupsBefore[$key]['rows'] ?? []);
            [$inHouse, $vendors] = $rows->partition(static fn (object $row): bool => $row->seller_is === 'admin');
            $portions[] = ['counted_in' => $countedIn, 'figures' => [
                'value' => (float) $rows->sum('paid_amount'),
                'before' => $before === null ? null : (float) $rowsBefore->sum('paid_amount'),
                'series' => self::line(rows: $rows, column: 'paid_amount', period: $period),
                'series_before' => $before === null ? [] : self::line(rows: $rowsBefore, column: 'paid_amount', period: $before),
                'in_house' => self::line(rows: $inHouse, column: 'paid_amount', period: $period),
                'vendors' => self::line(rows: $vendors, column: 'paid_amount', period: $period),
            ]];
        }

        return $this->money->blocks(portions: $portions, market: $period->market);
    }

    private function sharesOf(DashboardPeriod $period): array
    {
        $portions = [];

        foreach (self::groupsOf(rows: $this->figures->getSharesPerMoment(period: $period)) as $countedIn) {
            [$inHouse, $vendors] = collect($countedIn['rows'])->partition(static fn (object $row): bool => $row->seller_is === 'admin');
            $portions[] = ['counted_in' => $countedIn, 'figures' => [
                'value' => (float) ($inHouse->sum('seller_amount') + $vendors->sum('seller_amount') + $vendors->sum('admin_commission')),
                'before' => null,
                'in_house' => self::line(rows: $inHouse, column: 'seller_amount', period: $period),
                'vendors' => self::line(rows: $vendors, column: 'seller_amount', period: $period),
                'commission' => self::line(rows: $vendors, column: 'admin_commission', period: $period),
            ]];
        }

        return $this->money->blocks(portions: $portions, market: $period->market);
    }

    /** The reports print a block for a period without a row; here it is no block, and {@see FiguresInMoney} says which money the zero is in. */
    private static function groupsOf(Collection $rows): array
    {
        return $rows->isEmpty() ? [] : TotalsInCurrencyBlocks::groupsOf(rows: $rows);
    }

    /**
     * One figure for every bucket of a period: zero where nothing was sold, and null where the bucket has not come yet, so that a line stops at
     * today instead of falling.
     *
     * @param iterable<object> $rows
     * @return list<float|null>
     */
    private static function line(iterable $rows, string $column, DashboardPeriod $period): array
    {
        $places = $period->places();

        foreach ($rows as $row) {
            if (array_key_exists((string) $row->moment, $places)) {
                $places[(string) $row->moment] += (float) $row->{$column};
            }
        }

        return array_values($places);
    }
}
