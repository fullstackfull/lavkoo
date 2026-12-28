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

    /** What the piece costs in the sale, in the money the product is stored in; below nought when the discount is more than the price. */
    public static function priceOf(StockClearanceProduct $piece, ?StockClearanceSetup $sale): float
    {
        $price = (float) $piece->product?->unit_price;
        $isShare = $sale?->discount_type === 'flat' || $piece->discount_type === 'percentage';

        return $price - ($isShare ? $price * $piece->discount_amount / 100 : (float) $piece->discount_amount);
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
