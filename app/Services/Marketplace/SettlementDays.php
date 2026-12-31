<?php

namespace App\Services\Marketplace;

use Carbon\CarbonImmutable;

/** One rhythm in which settlements are drawn, and the days it falls on. */
final readonly class SettlementDays
{
    public const EVERY_DAY = 'every_day';

    public const WEEKLY = 'weekly';

    public const TWICE_A_MONTH = 'twice_a_month';

    public const MONTHLY = 'monthly';

    /** Only a person draws them. */
    public const BY_HAND = 'by_hand';

    public const RHYTHMS = [self::EVERY_DAY, self::WEEKLY, self::TWICE_A_MONTH, self::MONTHLY, self::BY_HAND];

    /** The last day of the month every month has. */
    public const LAST_DAY = 28;

    private const SECOND_HALF_BEGINS = 16;

    public function __construct(public string $rhythm, public int $weekday = 1, public int $dayOfMonth = 1)
    {
    }

    /** The latest day of this rhythm up to and with this one, or null when there is none. */
    public function latestUpTo(CarbonImmutable $day): ?CarbonImmutable
    {
        $day = $day->startOfDay();

        return match ($this->rhythm) {
            self::EVERY_DAY => $day,
            self::WEEKLY => $day->subDays(($day->dayOfWeekIso - $this->weekday + 7) % 7),
            self::TWICE_A_MONTH => $day->day($day->day >= self::SECOND_HALF_BEGINS ? self::SECOND_HALF_BEGINS : 1),
            self::MONTHLY => $day->day >= $this->dayOfMonth ? $day->day($this->dayOfMonth) : $day->subMonthNoOverflow()->day($this->dayOfMonth),
            default => null,
        };
    }

    public function nextAfter(CarbonImmutable $day): ?CarbonImmutable
    {
        $day = $day->startOfDay();

        return match ($this->rhythm) {
            self::EVERY_DAY => $day->addDay(),
            self::WEEKLY => $this->latestUpTo($day)->addWeek(),
            self::TWICE_A_MONTH => $day->day >= self::SECOND_HALF_BEGINS ? $day->startOfMonth()->addMonth() : $day->day(self::SECOND_HALF_BEGINS),
            self::MONTHLY => $this->latestUpTo($day)->addMonthNoOverflow(),
            default => null,
        };
    }
}
