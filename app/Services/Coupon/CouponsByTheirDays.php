<?php

namespace App\Services\Coupon;

use App\Models\Coupon;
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
        $today = now()->toDateString();
        $coupons->where($coupons->qualifyColumn('status'), 1);

        return match ($days) {
            self::RUNNING => $coupons->whereDate($coupons->qualifyColumn('start_date'), '<=', $today)->whereDate($coupons->qualifyColumn('expire_date'), '>=', $today),
            self::COMING => $coupons->whereDate($coupons->qualifyColumn('start_date'), '>', $today),
            self::OVER => $coupons->whereDate($coupons->qualifyColumn('expire_date'), '<', $today)->whereDate($coupons->qualifyColumn('start_date'), '<=', $today),
        };
    }

    /**
     * How many of these coupons stand in each state, and how many are switched on and off.
     *
     * @return array{running: int, coming: int, over: int, on: int, off: int}
     */
    public static function count(Builder $coupons): array
    {
        $today = now()->toDateString();
        $row = $coupons->clone()->toBase()->selectRaw(
            'SUM(CASE WHEN status = 1 AND DATE(start_date) <= ? AND DATE(expire_date) >= ? THEN 1 ELSE 0 END) AS running_now, '
            . 'SUM(CASE WHEN status = 1 AND DATE(start_date) > ? THEN 1 ELSE 0 END) AS not_begun, '
            . 'SUM(CASE WHEN status = 1 AND DATE(start_date) <= ? AND DATE(expire_date) < ? THEN 1 ELSE 0 END) AS gone_by, '
            . 'SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) AS switched_on, COUNT(*) AS everything',
            [$today, $today, $today, $today, $today],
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
}
