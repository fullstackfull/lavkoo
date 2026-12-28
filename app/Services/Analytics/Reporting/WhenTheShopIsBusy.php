<?php

namespace App\Services\Analytics\Reporting;

/** The visits and the orders of a window by the day of the week and the hour they began in. The days that were rolled up keep the two apart, so this reads the visits themselves. */
final class WhenTheShopIsBusy
{
    public function __construct(private readonly RealTraffic $traffic)
    {
    }

    /** @return array{visits: list<list<int>>, orders: list<list<int>>} seven days from Sunday, 24 hours each */
    public function of(Window $window): array
    {
        $visits = $orders = array_fill(0, 7, array_fill(0, 24, 0));
        $rows = $this->traffic->sessionsOf($window)
            ->selectRaw($this->dayAndHour() . ' moment, COUNT(*) visits, SUM(orders) orders')
            ->groupBy('moment')
            ->get();

        foreach ($rows as $row) {
            [$day, $hour] = array_map(intval(...), explode(' ', (string) $row->moment));
            $visits[$day][$hour] += (int) $row->visits;
            $orders[$day][$hour] += (int) $row->orders;
        }

        return ['visits' => $visits, 'orders' => $orders];
    }

    /**
     * The hour that is highest, and how much of the whole began in it.
     *
     * @param list<list<int>> $hours
     * @return array{day: int, hour: int, count: int, share: float}|null
     */
    public static function highest(array $hours): ?array
    {
        $all = array_sum(array_map(array_sum(...), $hours));

        if ($all === 0) {
            return null;
        }

        $most = max(array_map(max(...), $hours));

        foreach ($hours as $day => $counts) {
            $hour = array_search($most, $counts, true);

            if ($hour !== false) {
                return ['day' => $day, 'hour' => (int) $hour, 'count' => $most, 'share' => round(100 * $most / $all, 1)];
            }
        }

        return null;
    }

    private function dayAndHour(): string
    {
        $moment = $this->traffic->connection()->getQueryGrammar()->wrap('started_at');

        return match ($this->traffic->connection()->getDriverName()) {
            'sqlite' => "strftime('%w %H', {$moment})",
            'pgsql' => "to_char({$moment}, 'D')::int - 1 || ' ' || to_char({$moment}, 'HH24')",
            'sqlsrv' => "CONCAT((DATEPART(weekday, {$moment}) + @@DATEFIRST - 1) % 7, ' ', DATEPART(hour, {$moment}))",
            default => "CONCAT(DAYOFWEEK({$moment}) - 1, ' ', HOUR({$moment}))",
        };
    }
}
