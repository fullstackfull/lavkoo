<?php

namespace App\Services\Monitoring\Support;

use Illuminate\Support\Carbon;

/**
 * A window of time cut into places of equal length, also the ones nothing was written for: an hour without a record is a gap in the
 * drawing and not a neighbour pushed closer.
 */
final class WindowInPlaces
{
    /** range => [minutes of the window, minutes of one place] */
    private const CUTS = [
        'live' => [5, 1],
        '15m' => [15, 1],
        '1h' => [60, 1],
        '6h' => [360, 5],
        '24h' => [1440, 60],
        '7d' => [10080, 180],
        '30d' => [43200, 1440],
        '90d' => [129600, 1440],
    ];

    private readonly int $step;
    private readonly int $first;
    private readonly int $count;

    public function __construct(private readonly string $range)
    {
        [$minutes, $place] = self::CUTS[$range] ?? self::CUTS['1h'];
        $this->step = $place * 60;
        $last = intdiv(Clock::now()->getTimestamp(), $this->step) * $this->step;
        $this->count = intdiv($minutes, $place) + 1;
        $this->first = $last - ($this->count - 1) * $this->step;
    }

    /**
     * @param  array<int, array<string, mixed>>  $points  each with its moment under `t`
     * @return list<int|float|null> what the points of a place come to; null where there is none
     */
    public function sums(array $points, string $field): array
    {
        return $this->gather($points, static fn (?float $before, array $point): float => ($before ?? 0) + (float) ($point[$field] ?? 0));
    }

    /** @return list<float|null> the last reading of each place */
    public function levels(array $points, string $field = 'v'): array
    {
        return $this->gather($points, static fn (?float $before, array $point): ?float => isset($point[$field]) ? (float) $point[$field] : $before);
    }

    /** @return list<float|null> the mean of each place, a point counting as often as `$weight` says */
    public function means(array $points, string $field, string $weight): array
    {
        $sums = $this->gather($points, static fn (?float $before, array $point): float => ($before ?? 0) + (float) ($point[$field] ?? 0) * (float) ($point[$weight] ?? 0));

        return array_map(static fn (?float $sum, int|float|null $weighs): ?float => $weighs ? $sum / $weighs : null, $sums, $this->sums($points, $weight));
    }

    /** @return array{labels: list<string>, marks: list<string>, longLabels: list<string>} how the places are called under the drawing, on its marks and in a sentence */
    public function names(): array
    {
        $moments = array_map(fn (int $place): Carbon => Clock::display($this->first + $place * $this->step), range(0, $this->count - 1));
        $days = $this->step >= 86400;
        $written = static fn (string $format): array => array_map(static fn (Carbon $moment): string => dateForItsReaders(date: $moment, format: $format), $moments);

        return [
            'labels' => $written($days ? 'j' : ($this->range === '7d' ? 'D H:i' : 'H:i')),
            'marks' => $written($days ? 'j M' : ($this->range === '7d' ? 'D H:i' : 'H:i')),
            'longLabels' => $written($days ? 'l j F' : 'j F, H:i'),
        ];
    }

    /** @return list<int|float|null> */
    private function gather(array $points, callable $add): array
    {
        $places = array_fill(0, $this->count, null);
        foreach ($points as $point) {
            if (!isset($point['t'])) {
                continue;
            }
            $place = (int) floor((Clock::parse($point['t'])->getTimestamp() - $this->first) / $this->step);
            if ($place >= 0 && $place < $this->count) {
                $places[$place] = $add($places[$place], $point);
            }
        }

        return $places;
    }
}
