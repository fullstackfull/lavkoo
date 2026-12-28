<?php

namespace App\Services\Customer;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The columns a flow is drawn in: a day each for a month, a week each for half a year, a month each for two years and a year each beyond that. The first and the last may be
 * cut, because a column never holds a day that was not asked for.
 */
final class ColumnsOfTime
{
    private const NAMED_WEEKS = 9;

    /** @param list<array{begins: CarbonImmutable, ends: CarbonImmutable}> $columns */
    private function __construct(public readonly string $unit, public readonly array $columns)
    {
    }

    public static function between(CarbonInterface $from, CarbonInterface $to): self
    {
        [$first, $last] = [CarbonImmutable::parse($from)->startOfDay(), CarbonImmutable::parse($to)->startOfDay()];
        $days = (int) $first->diffInDays($last) + 1;
        $unit = match (true) { $days <= 31 => 'day', $days <= 190 => 'week', $days <= 750 => 'month', default => 'year' };

        $columns = [];
        for ($begins = $first; $begins->lte($last); $begins = $next) {
            $next = $begins->startOf($unit)->add($unit, 1);
            $columns[] = ['begins' => $begins, 'ends' => $next->subDay()->min($last)];
        }

        return new self(unit: $unit, columns: $columns);
    }

    /** The column a day, written Y-m-d, falls into. */
    public function placeOf(string $day): ?int
    {
        foreach ($this->columns as $place => $column) {
            if ($day >= $column['begins']->toDateString() && $day <= $column['ends']->toDateString()) {
                return $place;
            }
        }

        return null;
    }

    /** Whether a column has room for its name: a week is written with its month, which is wider than its column. */
    public function isNamed(int $place): bool
    {
        return $this->unit !== 'week' || $place % (int) ceil(count($this->columns) / self::NAMED_WEEKS) === 0;
    }

    /** What stands under a column. */
    public function nameOf(int $place): string
    {
        $begins = $this->columns[$place]['begins'];

        return match ($this->unit) {
            'day' => $begins->format('j'),
            'week' => dateForItsReaders($begins, 'j M'),
            'month' => dateForItsReaders($begins, 'M'),
            default => $begins->format('Y'),
        };
    }

    /** What stands under it a second time, where the name alone would not say which month or year it is. */
    public function belongsTo(int $place): ?string
    {
        $inside = match ($this->unit) { 'day' => 'month', 'month' => 'year', default => null };
        $begins = $this->columns[$place]['begins'];
        if ($inside === null || ($place > 0 && $begins->isSameAs($inside === 'month' ? 'Y-m' : 'Y', $this->columns[$place - 1]['begins']))) {
            return null;
        }

        return $inside === 'month' ? dateForItsReaders($begins, 'F') : $begins->format('Y');
    }

    /** The whole name of a column, for who points at it or hears it. */
    public function wholeNameOf(int $place): string
    {
        ['begins' => $begins, 'ends' => $ends] = $this->columns[$place];

        return match ($this->unit) {
            'day' => dateForItsReaders($begins, 'l j F Y'),
            'week' => dateForItsReaders($begins, 'j F') . ' – ' . dateForItsReaders($ends, 'j F Y'),
            'month' => dateForItsReaders($begins, 'F Y'),
            default => $begins->format('Y'),
        };
    }
}
