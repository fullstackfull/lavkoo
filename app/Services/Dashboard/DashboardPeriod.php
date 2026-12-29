<?php

namespace App\Services\Dashboard;

use App\Services\Marketplace\ShopInTheGrant;
use App\Services\Reports\ReportWindow;
use App\Services\SellerCenter\Revenue;
use Carbon\Carbon;

/** What a dashboard is asked to show: a period, the one it is held against, one market or all of them, and the orders of everybody or of one shop. */
final class DashboardPeriod
{
    public const EVERYTHING = 'everything';

    /** What the dashboard offers, in the order it is offered. */
    public const TYPES = [ReportWindow::TODAY, ReportWindow::THIS_WEEK, ReportWindow::THIS_MONTH, ReportWindow::THIS_YEAR, self::EVERYTHING, ReportWindow::CUSTOM];

    /** Four whole weeks: with fewer, a weekday was there three times and its neighbour four. */
    private const DAYS_THAT_SHOW_A_HABIT = 28;

    /** How the database writes the bucket a moment belongs to, and how PHP writes the same. */
    private const KEYS = [
        ReportWindow::BUCKET_HOUR => ['%Y-%m-%d %H', 'Y-m-d H'],
        ReportWindow::BUCKET_WEEKDAY => ['%Y-%m-%d', 'Y-m-d'],
        ReportWindow::BUCKET_DAY => ['%Y-%m-%d', 'Y-m-d'],
        ReportWindow::BUCKET_MONTH => ['%Y-%m', 'Y-m'],
        ReportWindow::BUCKET_YEAR => ['%Y', 'Y'],
    ];

    /** How a place of a chart is written: shortest where every place is, by itself where only some are, and in full where one is pointed at. */
    private const LABELS = [
        ReportWindow::BUCKET_HOUR => ['labels' => 'H:i', 'marks' => 'H:i', 'long_labels' => 'l H:i'],
        ReportWindow::BUCKET_WEEKDAY => ['labels' => 'l', 'marks' => 'l', 'long_labels' => 'l j F'],
        ReportWindow::BUCKET_DAY => ['labels' => 'j', 'marks' => 'j F', 'long_labels' => 'l j F'],
        ReportWindow::BUCKET_MONTH => ['labels' => 'M', 'marks' => 'F', 'long_labels' => 'F Y'],
        ReportWindow::BUCKET_YEAR => ['labels' => 'Y', 'marks' => 'Y', 'long_labels' => 'Y'],
    ];

    public function __construct(
        public readonly string          $type,
        public readonly ReportWindow    $window,
        public readonly ?string         $market = null,
        public readonly ?ShopInTheGrant $shop = null,
    )
    {
    }

    /** The period this one is held against, or null when it holds everything there is. */
    public function before(): ?self
    {
        return $this->type === self::EVERYTHING ? null : $this->ofTheSameOrders(type: $this->type, window: $this->window->previous());
    }

    /** The same period, or the last four weeks when it is shorter: at what hour people buy is a habit, and a day or a week does not show one. */
    public function longEnoughForAHabit(): self
    {
        $days = (int) $this->window->from->diffInDays($this->window->to->copy()->min(Carbon::now())) + 1;

        return $days >= self::DAYS_THAT_SHOW_A_HABIT ? $this : $this->ofTheSameOrders(
            type: ReportWindow::CUSTOM,
            window: ReportWindow::make(type: ReportWindow::CUSTOM, from: Carbon::today()->subDays(self::DAYS_THAT_SHOW_A_HABIT - 1)->toDateString(), to: Carbon::today()->toDateString()),
        );
    }

    /** The same place for a moment that was already read, as {@see momentInSql()} names it in the database. */
    public function momentOf(Carbon $at): string
    {
        return $at->format(self::KEYS[$this->window->bucket][1]);
    }

    public function momentInSql(): string
    {
        return self::KEYS[$this->window->bucket][0];
    }

    /** @return array<string, float|null> a place for every bucket of the period, by its key: nothing yet, and null where the bucket has not come */
    public function places(): array
    {
        $now = Carbon::now();
        $places = [];

        foreach ($this->window->moments() as $moment) {
            $places[$moment->format(self::KEYS[$this->window->bucket][1])] = $moment->greaterThan($now) ? null : 0.0;
        }

        return $places;
    }

    /**
     * One figure for every bucket of the period: zero where there was nothing, and null where the bucket has not come yet, so that a line stops at today
     * instead of falling.
     *
     * @param iterable<object|array<string, mixed>> $rows each with the `moment` it belongs to
     * @return list<float|null>
     */
    public function line(iterable $rows, string $column): array
    {
        $places = $this->places();

        foreach ($rows as $row) {
            $moment = (string) data_get($row, 'moment');

            if (array_key_exists($moment, $places)) {
                $places[$moment] += (float) data_get($row, $column);
            }
        }

        return array_values($places);
    }

    /**
     * What a column of the rows comes to, in all and by bucket, beside the same of the period before this one.
     *
     * @param iterable<object|array<string, mixed>> $rows
     * @param iterable<object|array<string, mixed>> $rowsBefore
     * @return array{value: int|float, before: int|float|null, series: list<float|null>, series_before: list<float|null>}
     */
    public function compared(iterable $rows, iterable $rowsBefore, string $column): array
    {
        $before = $this->before();

        return [
            'value' => collect($rows)->sum($column),
            'before' => $before === null ? null : collect($rowsBefore)->sum($column),
            'series' => $this->line(rows: $rows, column: $column),
            'series_before' => $before?->line(rows: $rowsBefore, column: $column) ?? [],
        ];
    }

    /**
     * The same of a column that counts, with the change in percent.
     *
     * @param iterable<object|array<string, mixed>> $rows
     * @param iterable<object|array<string, mixed>> $rowsBefore
     * @return array{value: int, before: ?int, change: ?float, series: list<float|null>, series_before: list<float|null>}
     */
    public function counted(iterable $rows, iterable $rowsBefore, string $column): array
    {
        ['value' => $value, 'before' => $before] = $compared = $this->compared(rows: $rows, rowsBefore: $rowsBefore, column: $column);

        return ['value' => $value, 'before' => $before, 'change' => $before === null ? null : Revenue::change(current: $value, previous: $before), ...$compared];
    }

    public function inWords(): string
    {
        $from = $this->window->from;
        $to = $this->window->to->copy()->min(Carbon::now());

        return match (true) {
            $from->isSameDay($to) => dateForItsReaders($from, 'j F Y'),
            $from->isSameMonth($to) => $from->day . ' – ' . dateForItsReaders($to, 'j F Y'),
            $from->isSameYear($to) => dateForItsReaders($from, 'j F') . ' – ' . dateForItsReaders($to, 'j F Y'),
            default => dateForItsReaders($from, 'j F Y') . ' – ' . dateForItsReaders($to, 'j F Y'),
        };
    }

    /**
     * @return array{type: string, bucket: string, words: string, before: ?string, labels: list<string>, long_labels: list<string>, marks: list<string>,
     *     before_labels: ?list<string>, before_marks: ?list<string>, before_long_labels: ?list<string>}
     */
    public function described(): array
    {
        $before = $this->before();

        return [
            'type' => $this->type,
            'bucket' => $this->window->bucket,
            'words' => $this->inWords(),
            'before' => $before?->inWords(),
            'labels' => $this->placesWritten(as: 'labels'),
            'long_labels' => $this->placesWritten(as: 'long_labels'),
            'marks' => $this->placesWritten(as: 'marks'),
            'before_labels' => $before?->placesWritten(as: 'labels'),
            'before_marks' => $before?->placesWritten(as: 'marks'),
            'before_long_labels' => $before?->placesWritten(as: 'long_labels'),
        ];
    }

    /** @return list<string> */
    private function placesWritten(string $as): array
    {
        $format = self::LABELS[$this->window->bucket][$as];

        return array_map(static fn (Carbon $moment): string => dateForItsReaders($moment, $format), $this->window->moments());
    }

    private function ofTheSameOrders(string $type, ReportWindow $window): self
    {
        return new self(type: $type, window: $window, market: $this->market, shop: $this->shop);
    }
}
