<?php

namespace App\Services\Delivery;

use App\Models\DeliveryMan;
use App\Models\WithdrawRequest;
use App\Services\DeliveryManBalanceService;
use App\Services\DeliveryManWithdrawService;
use Illuminate\Support\Collection;

/**
 * What a shop asks about the few people who carry its orders: what each has on them now, how much of the shop's cash they hold, what they earned, and who waits to be
 * paid. Every figure is of the riders of the one shop, a line for every money.
 */
final class RidersOfAShop
{
    public function __construct(
        private readonly RidersOnTheRoad $road,
        private readonly DeliveryManBalanceService $balances,
        private readonly DeliveryManWithdrawService $withdrawals,
    ) {
    }

    /** @return array{stands: array<string, int>, cash: Collection<int, array{written: string, holders: int}>, waitForPay: int} */
    public function atAGlance(int $sellerId): array
    {
        return [
            'stands' => $this->road->count(ofShop: $sellerId),
            'cash' => $this->road->cashInAllHands(ofShop: $sellerId),
            'waitForPay' => WithdrawRequest::query()->where('seller_id', $sellerId)->whereNotNull('delivery_man_id')->where('approved', 0)->count(),
        ];
    }

    /**
     * @param Collection<int, DeliveryMan> $riders riders of this shop
     * @return Collection<int, array{parcels: Collection<int, object>, account: Collection<int, array<string, mixed>>, asks: int, since: string|null}> by the id of the rider
     */
    public function each(Collection $riders, int $sellerId): Collection
    {
        $riderIds = $riders->pluck('id');
        $riders->loadMissing('wallet');
        $parcels = $this->road->parcelsOfEach(riderIds: $riderIds);
        $handedOver = $this->road->cashOf(riderIds: $riderIds);
        $asks = WithdrawRequest::query()->where('seller_id', $sellerId)->whereIn('delivery_man_id', $riderIds)->where('approved', 0)
            ->groupBy('delivery_man_id')->selectRaw('delivery_man_id, COUNT(*) AS asked')->toBase()->pluck('asked', 'delivery_man_id');

        return $riders->mapWithKeys(fn (DeliveryMan $rider): array => [$rider['id'] => [
            'parcels' => $parcels->get($rider['id'], collect()),
            'account' => $this->accountOf(rider: $rider),
            'asks' => (int) ($asks[$rider['id']] ?? 0),
            'since' => $handedOver[$rider['id']]['since'],
        ]]);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function accountOf(DeliveryMan $rider): Collection
    {
        return self::linesOf(account: $this->balances->accountOf(deliveryManId: $rider['id']), rider: $rider, withdrawable: (float) $this->withdrawals->withdrawableOf($rider->wallet));
    }

    /**
     * What lies between the shop and one rider, a line for every money and the platform's own first. While money is not kept apart it is the one wallet of the rider.
     *
     * @param Collection<int, array<string, mixed>>|null $account
     * @return Collection<int, array<string, mixed>>
     */
    public static function linesOf(?Collection $account, DeliveryMan $rider, float $withdrawable): Collection
    {
        $wallet = $rider->wallet;

        return $account ?? collect([[
            'is_platform_money' => true,
            'currency_code' => null,
            'cash_in_hand' => (float) $wallet?->cash_in_hand,
            'current_balance' => (float) $wallet?->current_balance,
            'pending_withdraw' => (float) $wallet?->pending_withdraw,
            'total_withdraw' => (float) $wallet?->total_withdraw,
            'withdrawable_balance' => $withdrawable,
            'total_earn' => (float) $wallet?->current_balance + (float) $wallet?->total_withdraw,
        ]]);
    }
}
