<?php

namespace App\Services\Coupon;

use App\Models\Coupon;
use App\Services\Markets\DayOfTheMarket;
use App\Services\Storefront\CouponCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Where the days of the coupons stand, for the head of their list: running, not begun yet, or over. A coupon that is switched off is in none of
 * the three, because nobody can use it whatever its days say. The days are whole days, as the basket reads them.
 */
final class CouponsByTheirDays
{
    public const RUNNING = 'running';

    public const COMING = 'coming';

    public const OVER = 'over';

    public const ALL = [self::RUNNING, self::COMING, self::OVER];

    public static function narrow(Builder $coupons, string $days): Builder
    {
        $coupons->where($coupons->qualifyColumn('status'), 1);

        return match ($days) {
            self::RUNNING => self::notOver(self::compare($coupons, column: 'start_date', operator: '<=')),
            self::COMING => self::compare($coupons, column: 'start_date', operator: '>'),
            self::OVER => self::compare(self::compare($coupons, column: 'expire_date', operator: '<'), column: 'start_date', operator: '<='),
        };
    }

    /** Those whose last day has not passed in their own market. */
    public static function notOver(Builder $coupons): Builder
    {
        return self::compare($coupons, column: 'expire_date', operator: '>=');
    }

    /**
     * How many of these coupons stand in each state, and how many are switched on and off.
     *
     * @return array{running: int, coming: int, over: int, on: int, off: int}
     */
    public static function count(Builder $coupons): array
    {
        ['sql' => $day, 'bindings' => $today] = self::today($coupons);
        $row = $coupons->clone()->toBase()->selectRaw(
            "SUM(CASE WHEN status = 1 AND DATE(start_date) <= {$day} AND DATE(expire_date) >= {$day} THEN 1 ELSE 0 END) AS running_now, "
            . "SUM(CASE WHEN status = 1 AND DATE(start_date) > {$day} THEN 1 ELSE 0 END) AS not_begun, "
            . "SUM(CASE WHEN status = 1 AND DATE(start_date) <= {$day} AND DATE(expire_date) < {$day} THEN 1 ELSE 0 END) AS gone_by, "
            . 'SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) AS switched_on, COUNT(*) AS everything',
            array_merge(...array_fill(0, 5, $today)),
        )->first();

        return [
            self::RUNNING => (int) $row->running_now,
            self::COMING => (int) $row->not_begun,
            self::OVER => (int) $row->gone_by,
            'on' => (int) $row->switched_on,
            'off' => (int) $row->everything - (int) $row->switched_on,
        ];
    }

    /** @return Collection<int, Coupon> those that run now and end before the others */
    public static function endingFirst(Builder $coupons, int $howMany = 3): Collection
    {
        return self::narrow(coupons: $coupons->clone(), days: self::RUNNING)
            ->orderBy($coupons->qualifyColumn('expire_date'))
            ->orderByDesc($coupons->qualifyColumn('id'))
            ->limit($howMany)
            ->get();
    }

    private static function compare(Builder $coupons, string $column, string $operator): Builder
    {
        ['sql' => $day, 'bindings' => $today] = self::today($coupons);

        return $coupons->whereRaw("DATE({$coupons->qualifyColumn($column)}) {$operator} {$day}", $today);
    }

    /** @return array{sql: string, bindings: list<string>} the day each coupon is judged by: its own market's where that was added, else the platform's */
    private static function today(Builder $coupons): array
    {
        return CouponCountry::isTracked()
            ? DayOfTheMarket::ofTheRow(column: $coupons->qualifyColumn('storefront_country'))
            : ['sql' => '?', 'bindings' => [DayOfTheMarket::todayIn(null)]];
    }
}
