<?php

namespace App\Services\Vendor;

use App\Models\Seller;
use Illuminate\Database\Eloquent\Builder;

/**
 * How the doors of the shops stand, for the head of their list: open, waiting for the platform to let them in, closed by the shop itself for a while, stopped by the
 * platform, or refused. A shop is away while it closed itself or while a day of its holiday runs, as `checkVendorAbility()` reads both.
 */
final class ShopsByTheirDoor
{
    public const OPEN = 'open';

    public const WAITING = 'waiting';

    public const AWAY = 'away';

    public const STOPPED = 'stopped';

    public const REFUSED = 'refused';

    public const ALL = [self::OPEN, self::WAITING, self::AWAY, self::STOPPED, self::REFUSED];

    private const BY_STATUS = ['approved' => self::OPEN, 'pending' => self::WAITING, 'suspended' => self::STOPPED, 'rejected' => self::REFUSED];

    public static function of(Seller $seller): ?string
    {
        $door = self::BY_STATUS[$seller->status] ?? null;

        return $door === self::OPEN && self::isAway(shop: $seller->shop) ? self::AWAY : $door;
    }

    public static function narrow(Builder $sellers, string $door): Builder
    {
        $status = $sellers->qualifyColumn('status');

        return match ($door) {
            self::OPEN => $sellers->where($status, 'approved')->whereDoesntHave('shop', self::closedByItself(...)),
            self::AWAY => $sellers->where($status, 'approved')->whereHas('shop', self::closedByItself(...)),
            self::WAITING => $sellers->where($status, 'pending'),
            self::STOPPED => $sellers->where($status, 'suspended'),
            self::REFUSED => $sellers->where($status, 'rejected'),
        };
    }

    /** @return array{all: int, open: int, waiting: int, away: int, stopped: int, refused: int} */
    public static function count(): array
    {
        $byStatus = Seller::query()->whoSell()->toBase()->selectRaw('status, COUNT(*) AS how_many')->groupBy('status')->pluck('how_many', 'status');
        $away = self::narrow(sellers: Seller::query(), door: self::AWAY)->count();

        return [
            'all' => (int) $byStatus->sum(),
            self::OPEN => (int) $byStatus->get('approved', 0) - $away,
            self::WAITING => (int) $byStatus->get('pending', 0),
            self::AWAY => $away,
            self::STOPPED => (int) $byStatus->get('suspended', 0),
            self::REFUSED => (int) $byStatus->get('rejected', 0),
        ];
    }

    private static function isAway(mixed $shop): bool
    {
        return checkVendorAbility(type: 'vendor', status: 'temporary_close', vendor: $shop)
            || checkVendorAbility(type: 'vendor', status: 'vacation_status', vendor: $shop);
    }

    private static function closedByItself(Builder $shops): void
    {
        $now = now()->toDateTimeString();
        $shops->where(static fn (Builder $closed): Builder => $closed
            ->where('temporary_close', 1)
            ->orWhere(static fn (Builder $holiday): Builder => $holiday
                ->where('vacation_status', 1)
                ->where(static fn (Builder $days): Builder => $days
                    ->whereNull('vacation_duration_type')
                    ->orWhere('vacation_duration_type', 'until_change')
                    ->orWhere(static fn (Builder $running): Builder => $running->where('vacation_start_date', '<=', $now)->where('vacation_end_date', '>=', $now)))));
    }
}
