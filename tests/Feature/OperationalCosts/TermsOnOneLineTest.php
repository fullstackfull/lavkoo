<?php

namespace Tests\Feature\OperationalCosts;

use App\Models\OperationalCostContract;
use App\Services\OperationalCosts\Contracts\TermsOnOneLine;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class TermsOnOneLineTest extends TestCase
{
    public function test_a_newer_version_begins_where_the_older_one_ends_and_one_without_an_end_runs_to_the_end_of_the_line(): void
    {
        [$first, $second] = [$this->contract('2026-01-01', '2026-06-30'), $this->contract('2026-07-01', null)];
        $line = TermsOnOneLine::of([$second, $first], CarbonImmutable::parse('2026-08-01 15:00'));

        $this->assertSame(0.0, $line->place($first)['at']);
        $this->assertFalse($line->place($first)['runs_on']);
        $this->assertSame($line->place($second)['at'], $line->place($first)['wide']);
        $this->assertTrue($line->place($second)['runs_on']);
        $this->assertEqualsWithDelta(100.0, $line->place($second)['at'] + $line->place($second)['wide'], 0.01);
        $this->assertGreaterThan($line->place($second)['at'], $line->today());
        $this->assertLessThan(100.0, $line->today());
    }

    public function test_the_marks_stay_few_however_long_the_line_is_and_stand_on_the_first_of_a_month(): void
    {
        foreach (['2026-07-20', '2025-02-10', '2011-03-04'] as $from) {
            $marks = TermsOnOneLine::of([$this->contract($from, null)], CarbonImmutable::parse('2026-08-01'))->marks();

            $this->assertGreaterThan(1, count($marks));
            $this->assertLessThanOrEqual(5, count($marks), $from);
            foreach ($marks as $mark) {
                $this->assertSame(1, $mark['day']->day);
            }
        }
    }

    public function test_a_contract_that_is_over_long_ago_and_one_that_has_not_begun_both_stand_on_the_line(): void
    {
        [$over, $coming] = [$this->contract('2024-01-01', '2024-01-01'), $this->contract('2027-01-01', '2027-12-31')];
        $line = TermsOnOneLine::of([$over, $coming], CarbonImmutable::parse('2026-08-01'));

        $this->assertGreaterThan(0, $line->place($over)['wide'], 'A contract of one day is one day long.');
        $this->assertLessThan($line->place($coming)['at'], $line->today());
        $this->assertLessThan(100.0, $line->place($coming)['at'] + $line->place($coming)['wide']);
    }

    private function contract(string $from, ?string $to): OperationalCostContract
    {
        return new OperationalCostContract(['effective_from' => $from, 'effective_to' => $to]);
    }
}
