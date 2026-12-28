<?php

namespace App\Services\Monitoring\Support;

use App\Services\Monitoring\Metric;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The last year, one stone for each day: how many of the looks of that day found the shop well, and how many incidents began on it. */
final class WallOfDays
{
    public const DAYS = 364;
    private const CRACKED_BELOW = 99.0;
    private const BROKEN_BELOW = 90.0;
    private const MOST_INCIDENTS = 5000;

    public function __construct(private readonly SeriesReader $reader)
    {
    }

    /** @return array{state: string, note: ?string, days: list<array{date: string, looks: int, share: ?float, incidents: int, stone: string}>, looked_at: int, whole: int} */
    public function build(): array
    {
        $today = Clock::now()->startOfDay();
        $first = $today->copy()->subDays(self::DAYS - 1);

        try {
            $looks = $this->looks(from: $first, today: $today);
            $incidents = $this->reader->connection()->table('monitoring_incidents')->where('started_at', '>=', $first)->limit(self::MOST_INCIDENTS)
                ->pluck('started_at')->countBy(fn ($startedAt) => Clock::parse($startedAt)->toDateString());
        } catch (\Throwable $exception) {
            return ['state' => 'failed', 'note' => Metric::describeFailure($exception), 'days' => [], 'looked_at' => 0, 'whole' => 0];
        }

        $days = [];
        for ($day = $first->copy(); $day->lte($today); $day->addDay()) {
            $date = $day->toDateString();
            $seen = $looks->get($date);
            $share = $seen && $seen['looks'] > 0 ? round(100 * $seen['well'] / $seen['looks'], 2) : null;
            $days[] = ['date' => $date, 'looks' => $seen['looks'] ?? 0, 'share' => $share, 'incidents' => (int) $incidents->get($date, 0), 'stone' => self::stone(share: $share)];
        }
        $measured = array_filter($days, static fn (array $stone) => $stone['share'] !== null);

        return [
            'state' => $measured === [] && $incidents->isEmpty() ? 'no_data' : 'ok',
            'note' => null,
            'days' => $days,
            'looked_at' => count($measured),
            'whole' => count(array_filter($measured, static fn (array $stone) => $stone['stone'] === 'whole')),
        ];
    }

    /** A day nobody looked at is no whole day: it has no stone. */
    public static function stone(?float $share): string
    {
        return match (true) {
            $share === null => 'none',
            $share < self::BROKEN_BELOW => 'broken',
            $share < self::CRACKED_BELOW => 'cracked',
            default => 'whole',
        };
    }

    /** The folded days, and the minutes of today that are not folded yet. */
    private function looks(Carbon $from, Carbon $today): Collection
    {
        $read = fn (string $resolution, Carbon $since, ?Carbon $until) => $this->reader->connection()->table('monitoring_series')
            ->where('metric', 'check.up')->where('resolution', $resolution)->where('bucket_at', '>=', $since)
            ->when($until !== null, fn ($query) => $query->where('bucket_at', '<', $until))
            ->groupBy('bucket_at')->get(['bucket_at', $this->reader->connection()->raw('SUM(samples) AS looks'), $this->reader->connection()->raw('SUM(value_sum) AS well')]);

        return $read('day', $from, $today)->concat($read('minute', $today, null))
            ->groupBy(fn ($row) => Clock::parse($row->bucket_at)->toDateString())
            ->map(fn (Collection $rows) => ['looks' => (int) $rows->sum('looks'), 'well' => (float) $rows->sum('well')]);
    }
}
