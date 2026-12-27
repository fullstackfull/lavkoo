<?php

namespace App\Utils;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The two days a panel's date filter names, read once for every screen that offers one.
 *
 * Five screens carried this filter and each read it by hand: `explode(' - ', $value)`, then `$dates[0]` and `$dates[1]`, then
 * `Carbon::createFromFormat` on each. A value that is not a range breaks that in one of two places, both measured through the routes
 * themselves: `1` has no readable day at all, so `createFromFormat('m/d/Y', '1')` throws `InvalidFormatException`, and `01/15/2026` is
 * one readable day with no second, so `$dates[1]` is an undefined key, which Laravel's `HandleExceptions::handleError` throws as an
 * `ErrorException`. Either way the screen answers 500 for a value that arrives off a hand-editable URL.
 *
 * Two of the five already asked `count($dates) !== 2 || !checkDateFormatInMDY($dates[0]) || !checkDateFormatInMDY($dates[1])` and
 * refused -- but the admin restock list then parsed with `'d M Y'`, a format that throws on every value that check accepts, so a range
 * the vendor panel filters by was refused there. Holding the check and the parse in one place is what stops them disagreeing: whatever
 * `checkDateFormatInMDY` accepts is what is parsed, because the same format string does both.
 *
 * Null means "no range this reader can use", which a caller reads as its screen needs: the lists redirect with
 * `Invalid_date_range_format`, because an operator is standing in front of them; the exports and the blog list carry on unfiltered,
 * because `exportRestockList(): BinaryFileResponse` has nowhere to say it and a filter nobody can spell is not a filter.
 */
final class DateRangeFilter
{
    private const FORMAT = 'm/d/Y';

    private const SEPARATOR = ' - ';

    /** The first day of a range whose reader names only its last. */
    private const LONG_AGO = '2000-01-01';

    /**
     * The range a list is asked for: written whole in one field, or as the two days of a filter window (`from` and `to`), of which one may be left open.
     */
    public static function askedIn(Request $request, string $field): string
    {
        $whole = RequestText::of($request->input($field));
        $from = RequestText::of($request->input('from'));
        $to = RequestText::of($request->input('to'));
        if ($whole !== '' || ($from === '' && $to === '')) {
            return $whole;
        }

        $days = [$from ?: self::LONG_AGO, $to ?: Carbon::today()->toDateString()];
        foreach ($days as $day) {
            if (!Carbon::hasFormat($day, 'Y-m-d')) {
                return implode(self::SEPARATOR, $days);
            }
        }

        return implode(self::SEPARATOR, array_map(fn (string $day): string => Carbon::createFromFormat('Y-m-d', $day)->format(self::FORMAT), $days));
    }

    /** Keeps the rows created on the days that were asked for, of which either may be left open. */
    public static function keepDays(Builder $query, ?string $from, ?string $to): Builder
    {
        return $query
            ->when(!empty($from), fn (Builder $query) => $query->where('created_at', '>=', trim($from) . ' 00:00:00'))
            ->when(!empty($to), fn (Builder $query) => $query->where('created_at', '<=', trim($to) . ' 23:59:59'));
    }

    /**
     * @return array{0: Carbon, 1: Carbon}|null The first day from its start and the last from its end, or null.
     */
    public static function fromMDY(mixed $value): ?array
    {
        $days = explode(self::SEPARATOR, RequestText::of($value));

        if (count($days) !== 2 || !checkDateFormatInMDY($days[0]) || !checkDateFormatInMDY($days[1])) {
            return null;
        }

        return [
            Carbon::createFromFormat(self::FORMAT, trim($days[0]))->startOfDay(),
            Carbon::createFromFormat(self::FORMAT, trim($days[1]))->endOfDay(),
        ];
    }
}
