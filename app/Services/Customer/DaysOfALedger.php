<?php

namespace App\Services\Customer;

use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * The two days a report over a ledger of the customers is asked for in its field `date`, written as its calendar writes them: `01 Dec 2026 - 27 Dec 2026`.
 *
 * `?date[]=x` hands the request an ARRAY, and a half-typed range has no second day, so a range that cannot be read is simply not applied.
 */
final class DaysOfALedger
{
    public const FORMAT = 'd M Y';

    /** @return array{asked: string, from: string, to: string}|null the days as Y-m-d */
    public static function askedIn(Request $request): ?array
    {
        $range = $request->query('date');
        $days = is_string($range) ? explode(' - ', $range) : [];
        if (count($days) !== 2
            || !Carbon::canBeCreatedFromFormat(date: $days[0], format: self::FORMAT)
            || !Carbon::canBeCreatedFromFormat(date: $days[1], format: self::FORMAT)) {
            return null;
        }

        return [
            'asked' => $range,
            'from' => Carbon::createFromFormat(self::FORMAT, $days[0])->toDateString(),
            'to' => Carbon::createFromFormat(self::FORMAT, $days[1])->toDateString(),
        ];
    }

    /** @return array<string, string> the periods somebody asks for most, as the field would write them */
    public static function usual(): array
    {
        $until = Carbon::today();

        return array_map(static fn (Carbon $begins): string => $begins->format(self::FORMAT) . ' - ' . $until->format(self::FORMAT), [
            'last_30_days' => $until->copy()->subDays(29),
            'this_month' => $until->copy()->startOfMonth(),
            'this_year' => $until->copy()->startOfYear(),
        ]);
    }
}
