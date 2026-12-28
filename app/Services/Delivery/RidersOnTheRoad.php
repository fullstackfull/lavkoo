<?php

namespace App\Services\Delivery;

use App\Models\DeliveryMan;
use App\Models\DeliverymanBalance;
use App\Models\DeliveryManTransaction;
use App\Models\DeliverymanWallet;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Services\DeliveryManBalanceService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Where the riders stand, for the head of their list: on the road with orders, free, off their shift, or stopped. The platform's own riders, or those of the one shop that
 * is named. The orders are read through their model, so an employee who works with some countries is told what is on the road there. The money is the riders' own books, a line for every currency and never a sum of two.
 */
final class RidersOnTheRoad
{
    public const ROAD = 'road';

    public const FREE = 'free';

    public const RESTING = 'resting';

    public const STOPPED = 'stopped';

    public const ALL = [self::ROAD, self::FREE, self::RESTING, self::STOPPED];

    /** Up to how many days ago an order left, for each stretch of the road; the last stretch is everything older. */
    public const STRETCHES = ['today' => 0, 'yesterday' => 1, 'week' => 6, 'longer' => null];

    public function __construct(private readonly DeliveryManBalanceService $balances)
    {
    }

    public static function narrow(Builder $riders, string $stand): Builder
    {
        $underway = static fn (Builder $orders): Builder => $orders->where($orders->qualifyColumn('order_status'), 'out_for_delivery');

        return match ($stand) {
            self::ROAD => $riders->where('is_active', 1)->whereHas('orders', $underway),
            self::FREE => $riders->where('is_active', 1)->where('is_online', 1)->whereDoesntHave('orders', $underway),
            self::RESTING => $riders->where('is_active', 1)->where('is_online', '!=', 1)->whereDoesntHave('orders', $underway),
            self::STOPPED => $riders->where('is_active', '!=', 1),
        };
    }

    /** Riders who still have cash of the platform on them, in whatever money. */
    public function narrowToHolders(Builder $riders): Builder
    {
        $holds = static fn (Builder $books): Builder => $books->where('cash_in_hand', '>', 0);

        return $riders->where(fn (Builder $either): Builder => $either
            ->whereIn($riders->qualifyColumn('id'), $holds(DeliverymanWallet::query())->select('delivery_man_id'))
            ->when($this->balances->isKeptPerCurrency(), static fn (Builder $either): Builder => $either
                ->orWhereIn($riders->qualifyColumn('id'), $holds(DeliverymanBalance::query())->select('delivery_man_id'))));
    }

    /** @return array{all: int, road: int, free: int, resting: int, stopped: int} */
    public function count(int $ofShop = 0): array
    {
        $riders = self::ridersOf(shop: $ofShop);

        return ['all' => $riders->count(), ...collect(self::ALL)->mapWithKeys(static fn (string $stand): array => [$stand => self::narrow(riders: $riders->clone(), stand: $stand)->count()])->all()];
    }

    /** @return Collection<int, DeliveryMan> those on the road, each with `underway_count`, whoever carries the most first */
    public function onTheirWay(int $most): Collection
    {
        return self::narrow(riders: self::ridersOf(shop: 0), stand: self::ROAD)
            ->withCount(['orders as underway_count' => static fn (Builder $orders): Builder => $orders->where('order_status', 'out_for_delivery')])
            ->orderByDesc('underway_count')
            ->orderBy('id')
            ->limit($most)
            ->get();
    }

    /**
     * What each of these riders carries now, counted by how long ago it left the shop.
     *
     * @param Collection<int, int|string> $riderIds
     * @return Collection<int, array<string, int>> by the id of the rider
     */
    public function carriedBy(Collection $riderIds): Collection
    {
        return $this->underway(riderIds: $riderIds)->groupBy('delivery_man_id')->map(static fn (Collection $carried): array => array_merge(
            array_fill_keys(array_keys(self::STRETCHES), 0),
            $carried->countBy('stretch')->all(),
        ));
    }

    /** @return Collection<string, Collection<int, object>> the orders one rider has on them, by the stretch of the road they lie on, the one that left first in front */
    public function parcelsOf(int|string $riderId): Collection
    {
        return $this->underway(riderIds: collect([$riderId]))->sortBy('left_at')->groupBy('stretch');
    }

    /**
     * @param Collection<int, int|string> $riderIds
     * @return Collection<int, Collection<int, object>> by the id of the rider: what they have on them, the order that left first in front
     */
    public function parcelsOfEach(Collection $riderIds): Collection
    {
        return $this->underway(riderIds: $riderIds)->sortBy('left_at')->groupBy('delivery_man_id');
    }

    /**
     * @param Collection<int, int|string> $riderIds
     * @return Collection<int, object> every order on its way with one of them, with `left_at` and `stretch`
     */
    private function underway(Collection $riderIds): Collection
    {
        $orders = Order::query()->whereIn('delivery_man_id', $riderIds)->where('order_status', 'out_for_delivery')->toBase()->get(['id', 'delivery_man_id', 'updated_at']);
        $left = OrderStatusHistory::query()->whereIn('order_id', $orders->pluck('id'))->where('status', 'out_for_delivery')
            ->groupBy('order_id')->selectRaw('order_id, MAX(created_at) AS left_at')->toBase()->pluck('left_at', 'order_id');

        return $orders->each(static function (object $order) use ($left): void {
            $order->left_at = $left[$order->id] ?? $order->updated_at;
            $order->stretch = self::stretchOf(leftAt: $order->left_at);
        });
    }

    private static function stretchOf(string $leftAt): string
    {
        $days = (int) CarbonImmutable::parse($leftAt)->startOfDay()->diffInDays(now()->startOfDay());

        return collect(self::STRETCHES)->search(static fn (?int $most): bool => $most === null || $days <= $most);
    }

    /**
     * The cash each of these riders has on them, written in its own money, and the day they last handed some over.
     *
     * @param Collection<int, int|string> $riderIds
     * @return Collection<int, array{cash: list<string>, since: string|null}> by the id of the rider
     */
    public function cashOf(Collection $riderIds): Collection
    {
        $handedOver = DeliveryManTransaction::query()->whereIn('delivery_man_id', $riderIds)->where('transaction_type', 'cash_in_hand')
            ->groupBy('delivery_man_id')->selectRaw('delivery_man_id, MAX(created_at) AS last_at')->toBase()->pluck('last_at', 'delivery_man_id');
        $books = $this->booksWithCash(ridersOnly: $riderIds)->groupBy('delivery_man_id');

        return $riderIds->mapWithKeys(static fn (int|string $id): array => [$id => [
            'cash' => $books->get($id, collect())->map(static fn (object $book): string => riderMoney(currencyCode: $book->currency_code, amount: $book->cash_in_hand))->values()->all(),
            'since' => $handedOver[$id] ?? null,
        ]]);
    }

    /** @return Collection<int, array{written: string, holders: int}> what all riders have on them, a line for every money */
    public function cashInAllHands(int $ofShop = 0): Collection
    {
        return $this->booksWithCash(ridersOnly: self::ridersOf(shop: $ofShop)->pluck('id'))
            ->groupBy(static fn (object $book): string => (string) $book->currency_code)
            ->map(static fn (Collection $books, string $code): array => [
                'written' => riderMoney(currencyCode: $code === '' ? null : $code, amount: $books->reduce(static fn (string $sum, object $book): string => bcadd($sum, (string) $book->cash_in_hand, 6), '0')),
                'holders' => $books->count(),
            ])
            ->sortByDesc('holders')
            ->values();
    }

    /** @return Collection<int, object> the row of every book that has cash on it, the platform's own money without a code */
    private function booksWithCash(Collection $ridersOnly): Collection
    {
        $own = DeliverymanWallet::query()->whereIn('delivery_man_id', $ridersOnly)->where('cash_in_hand', '>', 0)->toBase()
            ->get(['delivery_man_id', 'cash_in_hand'])->each(static function (object $book): void { $book->currency_code = null; });

        return !$this->balances->isKeptPerCurrency() ? $own : $own->concat(
            DeliverymanBalance::query()->whereIn('delivery_man_id', $ridersOnly)->where('cash_in_hand', '>', 0)->orderBy('currency_code')->toBase()
                ->get(['delivery_man_id', 'cash_in_hand', 'currency_code']),
        );
    }

    private static function ridersOf(int $shop): Builder
    {
        return DeliveryMan::query()->where('seller_id', $shop);
    }
}
