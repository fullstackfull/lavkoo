<?php

namespace App\Services;

use App\Enums\Wallet\CourierCashCollection;
use App\Models\DeliveryMan;
use App\Models\DeliveryManTransaction;
use App\Models\DeliverymanWallet;
use App\Traits\PreciseNumber;
use Illuminate\Support\Facades\DB;

class DeliveryManWalletService
{
    use PreciseNumber;

    public function getDeliveryManData(string|int $id, float $deliverymanCharge, float $cashInHand): array
    {
        return [
            'delivery_man_id' => $id,
            'current_balance' => $deliverymanCharge,
            'cash_in_hand' => $cashInHand,
            'pending_withdraw' => 0,
            'total_withdraw' => 0,
        ];
    }

    /**
     * Takes cash a delivery man is holding off their wallet and records the hand-over, in one transaction.
     *
     * Collecting cash is two writes that only mean anything together: a `delivery_man_transactions` row saying the shop or the platform
     * took the money, and the same amount off `cash_in_hand`. All three screens that collect -- the admin panel, the vendor panel and the
     * seller app -- used to read the wallet with nothing holding it, compare the typed figure, write the LEDGER ROW and only then write
     * the balance. So two collections sent together both passed the guard and both wrote a row, while the balance fell once, because the
     * second write was worked out from the same stale read: the books said twice as much cash had been handed over as the courier held.
     * And because the row went in before the balance, a save that failed left a recorded collection that never moved any money -- the
     * seller app answered `amount_receive_failed` with the row standing.
     *
     * The wallet row is the gate: it is read under its own lock inside the transaction that writes it, so a second collection waits and
     * then sees the cash the first took. Whose courier it is, is asked under that same lock when a shop is doing the collecting.
     *
     * @param string $collectedBy 'seller' or 'admin', which is what the ledger row records as the sort of user who collected
     * @param int|string|null $forSellerId the shop that must own the delivery man, or null when the platform collects
     * @param mixed $amountInBaseMoney the amount already converted into the money `cash_in_hand` is kept in, by the screen's own converter
     * @return CourierCashCollection `Collected`, or the refusal to answer with; anything but `Collected` wrote nothing
     */
    public function collect(
        int|string $deliveryManId,
        string $collectedBy,
        int|string|null $collectorId,
        int|string|null $forSellerId,
        mixed $amountInBaseMoney,
    ): CourierCashCollection {
        if (!is_numeric($amountInBaseMoney) || self::compare((string) $amountInBaseMoney, '0') <= 0) {
            return CourierCashCollection::NotAnAmount;
        }

        $amount = (string) $amountInBaseMoney;

        return DB::transaction(function () use ($deliveryManId, $collectedBy, $collectorId, $forSellerId, $amount): CourierCashCollection {
            $wallet = DeliverymanWallet::query()
                ->where('delivery_man_id', $deliveryManId)
                ->lockForUpdate()
                ->first();

            if ($forSellerId !== null && !$this->courierWorksForTheShop(deliveryManId: $deliveryManId, sellerId: $forSellerId)) {
                return CourierCashCollection::NotThisSellersCourier;
            }

            if ($wallet === null || self::compare($wallet->cash_in_hand ?? 0, $amount) < 0) {
                return CourierCashCollection::MoreThanCashInHand;
            }

            DeliveryManTransaction::query()->create(app(DeliveryManTransactionService::class)->getDeliveryManTransactionData(
                amount: (float) $amount,
                addedBy: $collectedBy,
                id: $deliveryManId,
                transactionType: 'cash_in_hand',
                userId: $collectorId,
            ));

            $wallet->forceFill(['cash_in_hand' => self::sub($wallet->cash_in_hand, $amount)])->save();

            return CourierCashCollection::Collected;
        });
    }

    /** Asked of the delivery man and not of their wallet: a courier who has never held cash has no wallet row, and is still their shop's. */
    private function courierWorksForTheShop(int|string $deliveryManId, int|string $sellerId): bool
    {
        return DeliveryMan::query()->whereKey($deliveryManId)->where('seller_id', $sellerId)->exists();
    }
}
