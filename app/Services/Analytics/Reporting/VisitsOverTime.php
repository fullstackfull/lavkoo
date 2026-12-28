<?php

namespace App\Services\Analytics\Reporting;

use Illuminate\Support\Carbon;

/** The visits and the orders of a window with those of the window before it, cut as finely as can be read: a day into its hours, a season into its days, and more than that into months. */
final class VisitsOverTime
{
    private const DAYS_THAT_CAN_BE_READ = 100;

    public function __construct(private readonly AnalyticsReporting $reporting, private readonly WhenTheShopIsBusy $hours)
    {
    }

    /**
     * What the skyline of the panels draws.
     *
     * @param list<array<string, mixed>> $trend the days of the window as the reporting tells them
     * @return array<string, mixed>
     */
    public function of(Window $window, array $trend): array
    {
        $before = Window::between($window->previousFromDate(), $window->previousToDate());
        [$now, $then] = $window->days === 1
            ? [$this->hoursOf($window), $this->hoursOf($before)]
            : [$this->inPlaces($trend, $window), $this->inPlaces($this->reporting->trend($before), $before)];
        $hasBefore = array_sum($then['visits']) > 0;

        return [
            'labels' => $now['labels'], 'marks' => $now['marks'], 'longLabels' => $now['long'], 'values' => $now['visits'], 'orders' => $now['orders'],
            'before' => $hasBefore ? $then['visits'] : [], 'ordersBefore' => $hasBefore ? $then['orders'] : [],
            'beforeLabels' => $then['labels'], 'beforeMarks' => $then['marks'], 'beforeLongLabels' => $then['long'],
            'back' => [], 'backBefore' => [],
        ];
    }

    private function hoursOf(Window $day): array
    {
        $counted = $this->hours->of($day);
        $sums = static fn (array $days): array => array_map(static fn (int $hour): int => array_sum(array_column($days, $hour)), range(0, 23));
        $labels = array_map(WordsOfTheVisits::ofHour(...), range(0, 23));

        return ['labels' => $labels, 'marks' => $labels, 'long' => $labels, 'visits' => $sums($counted['visits']), 'orders' => $sums($counted['orders'])];
    }

    private function inPlaces(array $trend, Window $window): array
    {
        $inMonths = $window->days > self::DAYS_THAT_CAN_BE_READ;
        $places = [];

        foreach ($trend as $point) {
            $day = Carbon::parse($point['date']);
            $place = $inMonths ? $day->format('Y-m') : $point['date'];
            $places[$place] ??= ['day' => $day, 'visits' => 0, 'orders' => 0];
            $places[$place]['visits'] += $point['sessions'];
            $places[$place]['orders'] += $point['orders'];
        }

        $places = array_values($places);
        $written = static fn (string $format): array => array_map(static fn (array $place): string => dateForItsReaders($place['day'], $format), $places);

        return [
            'labels' => $written($inMonths ? 'M' : 'j'), 'marks' => $written($inMonths ? 'F' : 'j F'), 'long' => $written($inMonths ? 'F Y' : 'l j F'),
            'visits' => array_column($places, 'visits'), 'orders' => array_column($places, 'orders'),
        ];
    }
}
