<?php

namespace App\Services\OperationalCosts\Contracts;

use App\Models\OperationalCostContract;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Contracts laid along one line of time, so that one sees which of them runs today, which is over and where a newer version takes over. Every place is a share
 * of the line in hundredths. A contract without an end runs on past the end of the line.
 */
final class TermsOnOneLine
{
    /** The marks of the line stand this many months apart: the smallest step that leaves few enough of them to be read. */
    private const STEPS_IN_MONTHS = [1, 2, 3, 6, 12, 24, 60, 120];

    private const MOST_MARKS = 5;

    private const LEAST_DAYS_AHEAD = 45;

    private function __construct(private readonly CarbonImmutable $from, private readonly CarbonImmutable $to, private readonly CarbonImmutable $today)
    {
    }

    /** @param iterable<OperationalCostContract> $contracts */
    public static function of(iterable $contracts, CarbonImmutable $today): self
    {
        $first = $last = $today->startOfDay();
        foreach ($contracts as $contract) {
            $first = $first->min($contract->effective_from);
            $last = $last->max($contract->effective_to ?? $contract->effective_from);
        }
        $from = $first->startOfMonth();

        return new self($from, $last->addDays(max(self::LEAST_DAYS_AHEAD, intdiv((int) $from->diffInDays($last), 6))), $today->startOfDay());
    }

    public function today(): float
    {
        return $this->at($this->today);
    }

    /** @return array{at: float, wide: float, runs_on: bool} where a contract begins, how much of the line it takes, and whether it has no end */
    public function place(OperationalCostContract $contract): array
    {
        $begins = $this->at($contract->effective_from);
        // The last day of a contract still belongs to it.
        $ends = $contract->effective_to === null ? 100.0 : $this->at($contract->effective_to->addDay());

        return ['at' => $begins, 'wide' => round(max(0, $ends - $begins), 2), 'runs_on' => $contract->effective_to === null];
    }

    /** @return list<array{day: CarbonImmutable, at: float}> the first days of months that are written under the line */
    public function marks(): array
    {
        $months = (int) $this->from->diffInMonths($this->to);
        $step = collect(self::STEPS_IN_MONTHS)->first(static fn (int $step): bool => intdiv($months, $step) < self::MOST_MARKS, max(self::STEPS_IN_MONTHS));
        $marks = [];
        for ($day = $this->from; $day->lte($this->to); $day = $day->addMonthsNoOverflow($step)) {
            $marks[] = ['day' => $day, 'at' => $this->at($day)];
        }

        return $marks;
    }

    private function at(CarbonInterface $day): float
    {
        return round(min(100, max(0, $this->from->diffInDays($day) / max(1, $this->from->diffInDays($this->to)) * 100)), 2);
    }
}
