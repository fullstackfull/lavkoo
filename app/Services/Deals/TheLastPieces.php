<?php

namespace App\Services\Deals;

use App\Models\StockClearanceProduct;
use App\Models\StockClearanceSetup;
use Illuminate\Support\Carbon;

/**
 * What the clearance sale of a shop says at this moment: whether a customer meets it, in which hours of the day, and what a last piece costs in it.
 * The days are whole days and the hours lie inside one day, exactly as `StockClearanceProduct::scopeCheckConfig` asks for them.
 */
final class TheLastPieces
{
    public const ASLEEP = 'asleep';

    private const MINUTES_OF_A_DAY = 1440;

    public static function stateOf(StockClearanceSetup $sale): string
    {
        $today = now()->toDateString();

        return match (true) {
            $sale->duration_end_date === null, $sale->duration_start_date === null => DealsByTheirDays::RESTING,
            $sale->duration_end_date->toDateString() < $today => DealsByTheirDays::OVER,
            !$sale->is_active => DealsByTheirDays::RESTING,
            $sale->duration_start_date->toDateString() > $today => DealsByTheirDays::COMING,
            self::isAwake(sale: $sale) => DealsByTheirDays::RUNNING,
            default => self::ASLEEP,
        };
    }

    /**
     * The hours of the day, as shares of its 24 hours; null when the sale holds the whole day. Hours that end before they begin are no hours at all.
     *
     * @return array{from: float, long: float}|null
     */
    public static function hoursOf(?StockClearanceSetup $sale): ?array
    {
        if ($sale?->offer_active_time !== 'specific_time' || !$sale->offer_active_range_start || !$sale->offer_active_range_end) {
            return null;
        }
        [$from, $to] = array_map(array: [$sale->offer_active_range_start, $sale->offer_active_range_end], callback: self::shareOfTheDay(...));

        return ['from' => $from, 'long' => max(0.0, $to - $from)];
    }

    public static function shareOfTheDay(\DateTimeInterface $moment): float
    {
        $moment = Carbon::instance($moment);

        return round(num: ($moment->hour * 60 + $moment->minute) / self::MINUTES_OF_A_DAY * 100, precision: 2);
    }

    /**
     * The days of the sale as the window of a shop shows them: how many there are, both ends counted, which of them have passed, and how many are
     * left or still to come. Null while the sale has no days.
     *
     * @return array{long: int, passed: int, left: int, toCome: int}|null
     */
    public static function daysOf(?StockClearanceSetup $sale): ?array
    {
        if (!$sale?->duration_start_date || !$sale->duration_end_date) {
            return null;
        }
        $today = now()->startOfDay();
        [$first, $last] = array_map(array: [$sale->duration_start_date, $sale->duration_end_date], callback: static fn (\DateTimeInterface $day): Carbon => Carbon::instance($day)->startOfDay());
        $long = max(1, (int) $first->diffInDays($last) + 1);

        return [
            'long' => $long,
            'passed' => min($long, max(0, (int) $first->diffInDays($today, false))),
            'left' => max(0, (int) $today->diffInDays($last, false) + 1),
            'toCome' => max(0, (int) $today->diffInDays($first, false)),
        ];
    }

    /**
     * The days and the hours of the sale the way its form sends them ("12/26/2026 12:00:00 AM - 01/27/2027 11:59:59 PM") and the way the fields
     * for a day and for an hour hold them. What was sent and refused comes before what is stored.
     *
     * @return array{days: string, from: string, until: string, hours: string, opens: string, closes: string}
     */
    public static function writtenInItsForm(?StockClearanceSetup $sale, mixed $daysSent = null, mixed $hoursSent = null): array
    {
        $span = static fn (?\DateTimeInterface $from, ?\DateTimeInterface $to, string $as): string => $from && $to ? $from->format($as) . ' - ' . $to->format($as) : '';
        $days = is_string($daysSent) ? $daysSent : $span($sale?->duration_start_date, $sale?->duration_end_date, 'm/d/Y h:i:s A');
        $hours = is_string($hoursSent) ? $hoursSent : $span($sale?->offer_active_range_start, $sale?->offer_active_range_end, 'h:i:s A');
        $ends = static function (string $written, string $as): array {
            $moments = array_map(array: explode(' - ', $written), callback: strtotime(...));

            return count($moments) === 2 && !in_array(false, $moments, true) ? array_map(array: $moments, callback: static fn (int $moment): string => date($as, $moment)) : ['', ''];
        };
        [$from, $until] = $ends($days, 'Y-m-d');
        [$opens, $closes] = $ends($hours, 'H:i');

        return ['days' => $days, 'from' => $from, 'until' => $until, 'hours' => $hours, 'opens' => $opens, 'closes' => $closes];
    }

    /** What the piece costs in the sale, in the money the product is stored in; below nought when the discount is more than the price. */
    public static function priceOf(StockClearanceProduct $piece, ?StockClearanceSetup $sale): float
    {
        $price = (float) $piece->product?->unit_price;
        $takenOff = (float) $piece->discount_amount;
        $isShare = $sale?->discount_type === 'flat' || $piece->discount_type === 'percentage';

        return $price - ($isShare ? $price * $takenOff / 100 : $takenOff);
    }

    private static function isAwake(StockClearanceSetup $sale): bool
    {
        $hours = self::hoursOf(sale: $sale);
        if ($hours === null) {
            return $sale->offer_active_time === 'always';
        }
        $now = self::shareOfTheDay(moment: now());

        return $now >= $hours['from'] && $now <= $hours['from'] + $hours['long'];
    }

    /**
     * Where the pieces of a shop stand in the line the operator made. The shop of the house is 0, and a shop nobody put in the line comes after all of it.
     *
     * @param array<int, int|string|null> $line
     */
    public static function placeInTheLine(int|string|null $shopId, array $line): int
    {
        $place = array_search((int) $shopId, array_map(intval(...), array_values($line)), true);

        return $place === false ? PHP_INT_MAX : $place;
    }
}
