<?php

namespace Tests\Unit\Reports;

use App\Services\Reports\ReportWindow;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A running period is held against as much of the one before it as has gone by, and a chart has a place for every bucket the period touches. */
class APeriodAndTheOneBeforeItTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-27 15:30:00');
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function runningPeriods(): array
    {
        return [
            'today is held against yesterday until this hour' => [ReportWindow::TODAY, '2026-12-26 00:00:00', '2026-12-26 15:30:00'],
            'a week against the week before until this weekday' => [ReportWindow::THIS_WEEK, '2026-12-14 00:00:00', '2026-12-20 15:30:00'],
            'a month against the same days of the month before' => [ReportWindow::THIS_MONTH, '2026-11-01 00:00:00', '2026-11-27 15:30:00'],
            'a year against the same days of the year before' => [ReportWindow::THIS_YEAR, '2025-01-01 00:00:00', '2025-12-27 15:30:00'],
        ];
    }

    #[DataProvider('runningPeriods')]
    public function test_a_running_period_is_held_against_the_same_length_of_the_one_before_it(string $type, string $from, string $to): void
    {
        $before = ReportWindow::make(type: $type)->previous();

        $this->assertSame([$from, $to], [$before->from->toDateTimeString(), $before->to->toDateTimeString()]);
    }

    public function test_the_last_day_of_a_long_month_is_held_against_the_last_day_of_a_short_one(): void
    {
        Carbon::setTestNow('2026-03-31 09:00:00');

        $before = ReportWindow::make(type: ReportWindow::THIS_MONTH)->previous();

        $this->assertSame(['2026-02-01', '2026-02-28'], [$before->from->toDateString(), $before->to->toDateString()]);
    }

    public function test_a_period_that_is_over_is_held_against_the_days_directly_before_it(): void
    {
        $before = ReportWindow::make(type: ReportWindow::CUSTOM, from: '2026-11-10', to: '2026-11-19')->previous();

        $this->assertSame(['2026-10-31 00:00:00', '2026-11-09 23:59:59'], [$before->from->toDateTimeString(), $before->to->toDateTimeString()]);
    }

    public function test_a_period_that_starts_late_in_a_month_has_a_place_for_every_month_it_touches(): void
    {
        $period = ReportWindow::make(type: ReportWindow::CUSTOM, from: '2026-01-31', to: '2026-03-15');

        $this->assertSame(['Jan', 'Feb', 'Mar'], array_keys($period->emptySeries()));
        $this->assertSame(['2026-01-01', '2026-02-01', '2026-03-01'], array_map(static fn (Carbon $moment): string => $moment->toDateString(), $period->moments()));
    }

    public function test_everything_there_is_is_drawn_by_the_month_until_it_is_longer_than_three_years(): void
    {
        $this->assertSame(ReportWindow::BUCKET_DAY, ReportWindow::since(first: Carbon::parse('2026-12-01'))->bucket);
        $this->assertSame(ReportWindow::BUCKET_MONTH, ReportWindow::since(first: Carbon::parse('2024-06-15 13:00:00'))->bucket);
        $this->assertSame(ReportWindow::BUCKET_YEAR, ReportWindow::since(first: Carbon::parse('2020-06-15'))->bucket);
        $this->assertCount(31, ReportWindow::since(first: Carbon::parse('2024-06-15 13:00:00'))->moments());
    }
}
