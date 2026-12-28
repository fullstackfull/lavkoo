<?php

namespace App\Services\Customer;

use App\Models\Order;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Where the customers stand by what they bought, for the head of their list: never yet, once, again and again, or gone quiet. Whoever bought nothing for
 * {@see self::QUIET_AFTER_DAYS} days is quiet, however much they bought before. The orders are read through their model, so an employee who works with some countries is
 * told what was bought there.
 */
final class CustomersByTheirOrders
{
    public const NEVER = 'never';

    public const ONCE = 'once';

    public const AGAIN = 'again';

    public const QUIET = 'quiet';

    public const ALL = [self::NEVER, self::ONCE, self::AGAIN, self::QUIET];

    public const QUIET_AFTER_DAYS = 90;

    public static function narrow(Builder $customers, string $standing): Builder
    {
        $boughtLately = static fn (Builder $orders): Builder => $orders->where($orders->qualifyColumn('created_at'), '>=', self::quietSince());

        return match ($standing) {
            self::NEVER => $customers->whereDoesntHave('orders'),
            self::ONCE => $customers->has('orders', '=', 1)->whereHas('orders', $boughtLately),
            self::AGAIN => $customers->has('orders', '>', 1)->whereHas('orders', $boughtLately),
            self::QUIET => $customers->has('orders')->whereDoesntHave('orders', $boughtLately),
        };
    }

    /** @return array{all: int, new: int, never: int, once: int, again: int, quiet: int} everybody but the account of the till, and those who came this month */
    public static function count(): array
    {
        $bought = Order::query()->where('is_guest', 0)->groupBy('customer_id')
            ->selectRaw('customer_id, COUNT(*) AS how_many, MAX(created_at) AS last_bought_at');
        $quietSince = self::quietSince()->toDateTimeString();

        $row = User::query()
            ->leftJoinSub($bought, 'bought', 'bought.customer_id', '=', 'users.id')
            ->where(static fn (Builder $customers): Builder => $customers->whereNull('users.email')->orWhere('users.email', '!=', 'walking@customer.com'))
            ->toBase()
            ->selectRaw(
                'COUNT(*) AS everybody, '
                . 'SUM(CASE WHEN users.created_at >= ? THEN 1 ELSE 0 END) AS came_this_month, '
                . 'SUM(CASE WHEN bought.how_many = 1 AND bought.last_bought_at >= ? THEN 1 ELSE 0 END) AS bought_once, '
                . 'SUM(CASE WHEN bought.how_many > 1 AND bought.last_bought_at >= ? THEN 1 ELSE 0 END) AS bought_again, '
                . 'SUM(CASE WHEN bought.last_bought_at < ? THEN 1 ELSE 0 END) AS gone_quiet',
                [now()->startOfMonth()->toDateTimeString(), $quietSince, $quietSince, $quietSince],
            )->first();

        $counts = [
            self::ONCE => (int) $row->bought_once,
            self::AGAIN => (int) $row->bought_again,
            self::QUIET => (int) $row->gone_quiet,
        ];

        return ['all' => (int) $row->everybody, 'new' => (int) $row->came_this_month, self::NEVER => (int) $row->everybody - array_sum($counts), ...$counts];
    }

    private static function quietSince(): CarbonInterface
    {
        return now()->subDays(self::QUIET_AFTER_DAYS);
    }
}
