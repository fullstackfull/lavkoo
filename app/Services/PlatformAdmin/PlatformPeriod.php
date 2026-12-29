<?php

namespace App\Services\PlatformAdmin;

use App\Exceptions\PlatformAdminApiException;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\Reports\ReportWindow;
use Carbon\CarbonInterface;

/**
 * A period of the dashboard inside the longest window this API reads, with that window as every other answer names it.
 *
 * What is longer is cut at its old end, as a window is ({@see PlatformWindow}): the year comes to its last days, and so does everything there is. A named
 * period is counted up to today, and the days of it that are still to come keep their places in its line.
 */
final readonly class PlatformPeriod
{
    /** A day no order is older than, so that everything there is reaches further back than any window. */
    private const BEFORE_EVERY_ORDER = '1970-01-01';

    private function __construct(public DashboardPeriod $period, public PlatformWindow $window)
    {
    }

    /**
     * @param string $type one of {@see DashboardPeriod::TYPES}
     * @param mixed $from the first day and
     * @param mixed $to the last, which count only where the days are chosen one by one
     *
     * @throws PlatformAdminApiException
     */
    public static function resolve(string $type, mixed $from, mixed $to, int $defaultDays, int $maxDays): self
    {
        $named = in_array($type, [ReportWindow::CUSTOM, DashboardPeriod::EVERYTHING], true) ? null : ReportWindow::make(type: $type);
        [$firstDay, $lastDay] = match ($type) {
            ReportWindow::CUSTOM => [$from, $to],
            DashboardPeriod::EVERYTHING => [self::BEFORE_EVERY_ORDER, null],
            default => [$named->from->toDateString(), null],
        };
        $window = PlatformWindow::resolve(from: $firstDay, to: $lastDay, defaultDays: $defaultDays, maxDays: $maxDays);

        return new self(
            period: new DashboardPeriod(
                type: $type,
                window: $named === null || $window->clamped
                    ? ReportWindow::make(type: ReportWindow::CUSTOM, from: $window->from->toDateString(), to: $window->to->toDateString())
                    : $named,
            ),
            window: $window,
        );
    }

    /** @return array{from: CarbonInterface, before: CarbonInterface, moment: string} what the figures of the period are asked with */
    public function range(): array
    {
        return ['from' => $this->window->startsAt(), 'before' => $this->window->endsBefore(), 'moment' => $this->period->momentInSql()];
    }

    /** @return array{from: CarbonInterface, before: CarbonInterface, moment: string}|null the same of the period it is held against, up to the second it has got to */
    public function rangeBefore(): ?array
    {
        $before = $this->period->before();

        return $before === null ? null : ['from' => $before->window->from, 'before' => $before->window->to->copy()->addSecond(), 'moment' => $before->momentInSql()];
    }
}
