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
     * Credits a delivery man for one delivery: the charge they earned, the cash they took at the door, and the ledger row that says so.
     *
     * Six places wrote this -- the admin panel, the vendor panel, the courier's own app and three seller-app endpoints -- and all six read
     * the wallet with nothing holding it, worked the sum out in PHP and wrote it back, outside any transaction and with the ledger row
     * written before the balance it belongs to. Two taps on one order therefore credited it twice: both read the same balance, both added
     * the charge to it, and the second write carried the first one away while two `deliveryman_charge` rows stood against one delivery.
     *
     * One of the six did worse. `RestAPI/v3/seller/OrderController::updateOrderDetails()` SET the two balances to this order's figures
     * instead of adding to them, so a courier holding 2,000 in collected cash who had earned 500 was left with this order's charge and
     * this order's cash and nothing else: the platform's own record of the money that courier owes it, erased by a delivery.
     *
     * The wallet's row is the gate here as it is for a collection: read under its own lock inside the transaction that writes both the
     * balances and the row, so a second credit waits and then adds to what the first one wrote.
     *
     * Both figures arrive in the base money and are added as they stand. `deliveryman_charge` is converted into base by the admin write
     * and `order_amount` is computed at checkout from base-money prices, so a surface that converts either of them again credits a rider
     * 100 for a 375 collection.
     *
     * @param mixed $chargeInBaseMoney what the delivery earned the courier; a charge of nothing files no ledger row, as before
     * @param mixed $cashInHandInBaseMoney what the courier took at the door, which each surface decides for itself
     * @param string $creditedBy what the ledger row records as the sort of user the credit came through: 'admin', 'seller', 'delivery_man'
     */
    public function creditTheDelivery(
        int|string $deliveryManId,
        mixed $chargeInBaseMoney,
        mixed $cashInHandInBaseMoney,
        string $creditedBy,
        int|string|null $creditorId = null,
    ): void {
        // A charge of zero or less pays nothing: the balance does not move and no row is filed. Before this, a negative charge was ADDED to
        // the balance -- a debit -- and the `<= 0` return below then skipped the ledger ROW and not the money, so a courier lost what a
        // delivery said it owed them with nothing in the books naming the delivery. The five screens that set `orders.deliveryman_charge`
        // refuse a negative figure now (`Order::DELIVERY_CHARGE_RULES`); this is the backstop in the one place that moves the balance, and
        // the discipline `collect()` below has always followed. The cash taken at the door is judged on its own and is untouched by this.
        $charge = is_numeric($chargeInBaseMoney) && self::compare((string) $chargeInBaseMoney, '0') > 0 ? (string) $chargeInBaseMoney : '0';
        $cashInHand = is_numeric($cashInHandInBaseMoney) ? (string) $cashInHandInBaseMoney : '0';

        DeliverymanWallet::query()->firstOrCreate(
            ['delivery_man_id' => $deliveryManId],
            $this->getDeliveryManData(id: $deliveryManId, deliverymanCharge: 0, cashInHand: 0),
        );

        DB::transaction(function () use ($deliveryManId, $charge, $cashInHand, $creditedBy, $creditorId): void {
            $wallet = DeliverymanWallet::query()
                ->where('delivery_man_id', $deliveryManId)
                ->lockForUpdate()
                ->first();

            $wallet->forceFill([
                'current_balance' => self::add($wallet->current_balance, $charge),
                'cash_in_hand' => self::add($wallet->cash_in_hand, $cashInHand),
            ])->save();

            if (self::compare($charge, '0') <= 0) {
                return;
            }

            DeliveryManTransaction::query()->create(app(DeliveryManTransactionService::class)->getDeliveryManTransactionData(
                amount: (float) $charge,
                addedBy: $creditedBy,
                id: $deliveryManId,
                transactionType: 'deliveryman_charge',
                userId: $creditorId,
            ));
        });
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
