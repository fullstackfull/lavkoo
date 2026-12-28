<?php

namespace App\Services\Deals;

use App\Models\FlashDeal;
use Illuminate\Support\Carbon;

/** The strip of the calendar a list of deals is drawn on: one measure for all its rows, with today on it. */
final class DealCalendar
{
    private const MOST_DAYS_BEFORE = 45;

    private const MOST_DAYS_AHEAD = 75;

    private function __construct(
        private readonly Carbon $from,
        private readonly Carbon $to,
    )
    {
    }

    /** @param iterable<FlashDeal> $deals */
    public static function of(iterable $deals): self
    {
        $today = now()->startOfDay();
        $deals = collect($deals);
        $from = $deals->map(static fn (FlashDeal $deal): Carbon => $deal->start_date->copy())->push($today->copy()->subDays(3))->min();
        $to = $deals->map(static fn (FlashDeal $deal): Carbon => $deal->end_date->copy()->addDay())->push($today->copy()->addDays(18))->max();

        return new self(
            from: $from->max($today->copy()->subDays(self::MOST_DAYS_BEFORE)),
            to: $to->min($today->copy()->addDays(self::MOST_DAYS_AHEAD)),
        );
    }

    /** How far along the strip a moment stands, in percent. */
    public function at(Carbon $moment): float
    {
        $share = $this->from->diffInMinutes($moment, false) / max(1, $this->from->diffInMinutes($this->to));

        return round(num: min(100, max(0, $share * 100)), precision: 2);
    }

    /** @return array{at: float, long: float, begins_before: bool, ends_after: bool, is_outside: bool} */
    public function place(FlashDeal $deal): array
    {
        $ends = $deal->end_date->copy()->addDay();
        $at = $this->at(moment: $deal->start_date);

        return [
            'at' => $at,
            'long' => round(num: $this->at(moment: $ends) - $at, precision: 2),
            'begins_before' => $deal->start_date->lt($this->from),
            'ends_after' => $ends->gt($this->to),
            'is_outside' => $ends->lte($this->from) || $deal->start_date->gte($this->to),
        ];
    }

    /** @return list<array{day: Carbon, at: float}> the days that are written over the strip: at most four, never one that would touch the edge */
    public function days(): array
    {
        $length = (int) $this->from->diffInDays($this->to);
        $step = max(7, (int) ceil($length / 4 / 7) * 7);
        $days = [];
        for ($day = $this->from->copy()->addDays((int) floor($step / 2)); $day->lt($this->to); $day->addDays($step)) {
            $days[] = ['day' => $day->copy(), 'at' => $this->at(moment: $day)];
        }

        return $days;
    }
}
