<?php

namespace App\Services\Monitoring\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** A window of time laid out as a strip: where a moment stands on it, and which hours are written under it. */
final class StripOfTime
{
    private readonly CarbonInterface $since;
    private readonly CarbonInterface $until;

    public function __construct(string $since, string $until)
    {
        $this->since = Carbon::parse($since);
        $this->until = Carbon::parse($until);
    }

    /** How far along the strip a moment stands, in per cent. What lies outside stands at its edge. */
    public function at(?string $moment): float
    {
        $length = max(1, $this->until->getTimestamp() - $this->since->getTimestamp());
        $passed = Carbon::parse($moment ?? $this->until)->getTimestamp() - $this->since->getTimestamp();

        return round(max(0, min(100, $passed / $length * 100)), 2);
    }

    /** How long a stretch from one moment to another is on the strip; one without an end is still going on. */
    public function length(string $from, ?string $to): float
    {
        return round($this->at(moment: $to) - $this->at(moment: $from), 2);
    }

    /**
     * Round hours or days spread over the strip.
     *
     * @return array<int, array{at: float, moment: CarbonInterface, format: string}>
     */
    public function marks(int $count = 6): array
    {
        $minutes = max(1, (int) $this->since->diffInMinutes($this->until, true));
        $step = collect([5, 10, 15, 30, 60, 120, 180, 240, 360, 720, 1440, 2880, 7200, 10080, 14400, 21600, 43200])->first(fn (int $step) => $minutes / $step <= $count) ?? 86400;
        $day = $this->since->copy()->startOfDay();
        $first = (int) ceil($day->diffInMinutes($this->since, true) / $step);
        $marks = [];
        for ($number = $first; ($moment = $day->copy()->addMinutes($number * $step))->lessThan($this->until); $number++) {
            $marks[] = ['at' => $this->at(moment: $moment->toDateTimeString()), 'moment' => $moment, 'format' => $step >= 1440 || ($moment->hour === 0 && $moment->minute === 0) ? 'j M' : 'H:i'];
        }

        return $marks;
    }
}
