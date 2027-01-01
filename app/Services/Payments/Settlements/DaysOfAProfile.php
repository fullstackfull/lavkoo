<?php

namespace App\Services\Payments\Settlements;

use App\Models\PaymentSettlementProfile;
use App\Services\Payments\Settlements\Enums\Cycle;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** The days of a provider: to which of them a payment belongs, and when its money is due. Counted in the time zone of the profile. */
final class DaysOfAProfile
{
    private const MIDNIGHT = '00:00';

    private const MIDDLE_OF_THE_MONTH = 15;

    /** After the hour the provider closes its day, a payment belongs to the next one. */
    public function dayOf(PaymentSettlementProfile $profile, CarbonInterface $at): CarbonImmutable
    {
        $there = CarbonImmutable::instance($at)->setTimezone($profile->time_zone);
        $isAfter = $profile->cut_off !== self::MIDNIGHT && $there->format('H:i') >= $profile->cut_off;

        return CarbonImmutable::parse($there->toDateString())->addDays($isAfter ? 1 : 0);
    }

    /** Null where nobody said how long it takes, or the provider pays only when it is asked. */
    public function dueOn(PaymentSettlementProfile $profile, CarbonInterface $at): ?CarbonImmutable
    {
        if ($profile->days_to_arrive === null) {
            return null;
        }
        $day = $this->dayOf(profile: $profile, at: $at);

        $closes = match (Cycle::from($profile->cycle)) {
            Cycle::Daily => $day,
            Cycle::Weekly => $day->addDays((($profile->cycle_day ?? CarbonInterface::SUNDAY) - $day->dayOfWeek + CarbonInterface::DAYS_PER_WEEK) % CarbonInterface::DAYS_PER_WEEK),
            Cycle::TwiceAMonth => $day->day <= self::MIDDLE_OF_THE_MONTH ? $day->day(self::MIDDLE_OF_THE_MONTH) : $day->endOfMonth()->startOfDay(),
            Cycle::Monthly => $this->closeOfTheMonth(day: $day, closesOn: $profile->cycle_day),
            Cycle::WhenAsked => null,
        };

        return $closes?->addDays($profile->days_to_arrive);
    }

    private function closeOfTheMonth(CarbonImmutable $day, ?int $closesOn): CarbonImmutable
    {
        $in = static fn (CarbonImmutable $month): CarbonImmutable => $month->day(min($closesOn ?? $month->daysInMonth, $month->daysInMonth));
        $close = $in($day);

        return $close->lessThan($day) ? $in($day->startOfMonth()->addMonth()) : $close;
    }
}
