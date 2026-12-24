<?php

namespace App\Traits;

use App\Models\Coupon;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\Seller;
use App\Services\DeliveryManBalanceService;
use App\Services\Marketplace\SellerDevices;
use App\Services\Settlement\AWalletSaleAtAShopsTill;
use App\Utils\ImageManager;

/**
 * What a seller must have settled before their account may close, and the closing itself.
 *
 * The seller app's own call (`RestAPI/v3/seller/SellerController::account_delete`) asked three questions before it deleted anything; the
 * older call on the same table (`RestAPI/v2/seller/SellerController::account_delete`) asked none of them -- it resolved the token and
 * called `$seller->delete()` -- and left the seller's coupons live for customers to keep spending (#306). Both now ask here, so the
 * questions cannot drift apart again or be answered on one surface alone.
 */
trait ClosesASellerAccountOnlyWhenNothingIsOutstanding
{
    /**
     * The first thing this seller has not settled, as the key and the sentence to answer with; null when nothing is outstanding.
     *
     * The order is the one v3 has always asked in, and the keys and sentences are its own, so the seller app reads the same answer from
     * both calls.
     *
     * @return array{key: string, message: string}|null
     */
    protected function whatThisSellerMustSettleBeforeClosing(int $sellerId): ?array
    {
        if ($this->countOfOngoingOrders(sellerId: $sellerId) > 0) {
            return ['key' => 'ongoing_order_left', 'message' => translate('please_make_sure_you_don`t_have_any_ongoing_order')];
        }

        if (!$this->adminCommissionIsCleared(sellerId: $sellerId)) {
            return ['key' => 'admin_commission_not_paid', 'message' => translate('please_clear_all_the_transaction_with_admin')];
        }

        if ($this->countOfDeliveryMenNotClearWithTheSeller(sellerId: $sellerId) > 0) {
            return ['key' => 'delivery_man_transaction_left', 'message' => translate('please_clear_all_the_transaction_with_delivery_man')];
        }

        return null;
    }

    /**
     * Everything the closing takes with it: the seller's own coupons stop being offered, their picture leaves the disk, and the phones of the
     * people who worked there are forgotten.
     *
     * The coupon deletion is v3's; v2 deleted the seller and left the coupons, so a closed shop's discount was still claimable at
     * checkout. The seller row is soft-deleted, which is what keeps an order's history readable (E-08).
     */
    protected function closeTheAccountOf(Seller $seller): void
    {
        Coupon::where(['coupon_bearer' => 'seller', 'seller_id' => $seller->id])->delete();
        ImageManager::delete('/seller/' . $seller['image']);
        $seller->delete();
        app(SellerDevices::class)->letGoOfTheShop(sellerId: $seller->id);
    }

    /**
     * Commission the platform and this seller have never cleared between them: a delivered order whose settlement never moved.
     *
     * This asked `sum(order_transactions.admin_commission) >= seller_wallets.admin_commission` -- a column that table has never had.
     * Eloquent answered the undeclared attribute with null, `?? 0` made it zero, and a sum of a non-negative column is never below
     * zero, so the question refused nothing on either surface from the day it was written. Card #308 settled what belongs here.
     *
     * `commission_given` is the only commission figure `seller_wallets` carries, and comparing the two aggregates is NOT the fix.
     * {@see \App\Services\Settlement\DeliverySettlement} writes an order's single transaction row and adds the same commission to
     * `commission_given` in the same breath: `bookTheMoneyAlreadyTaken()` flips the prepaid row, written at order time on `hold`, to
     * `disburse`, and `bookTheMoneyCollectedOnDelivery()` writes the cash row already on `disburse`. The two aggregates therefore
     * differ by exactly the rows still on hold -- but nothing clears a hold row when an order is cancelled or returned, so a seller
     * with one cancelled prepaid order would never be able to close their account again. The rows are the honest question, and only
     * for an order that reached the customer.
     *
     * That is the predicate the platform's own monitoring already asks, as F7: delivered, and the settlement is still on hold
     * ({@see \App\Services\Monitoring\Panels\PaymentsPanel::codNotDisbursed()}). `PaymentsPanel::SETTLEMENT_STATUSES` records that
     * the column holds `hold` or `disburse`, and `canceled` where the money of a sale at the shop's till went back to its customer. That one owes nobody
     * anything; any other value refuses rather than clears.
     *
     * The reach is the reach the ongoing-order question above already has: both `Order` and `OrderTransaction` carry
     * `StaffCountryOrderScope`, and `Order` carries `SellerMarketOrderScope` as well, so a scope that narrows one narrows both.
     */
    private function adminCommissionIsCleared(int $sellerId): bool
    {
        return OrderTransaction::query()
            ->where(['seller_is' => 'seller', 'seller_id' => $sellerId])
            ->whereNotIn('status', ['disburse', AWalletSaleAtAShopsTill::CLOSED])
            ->whereHas('order', static fn ($query) => $query->where('order_status', 'delivered'))
            ->doesntExist();
    }

    /** A courier of this seller's who is still holding cash and carrying a balance. */
    private function countOfDeliveryMenNotClearWithTheSeller(int $sellerId): int
    {
        return DeliveryMan::whereHas('wallet', function ($query) {
            return $query->where('current_balance', '!=', 0)->where('cash_in_hand', '!=', 0);
        })->where('seller_id', $sellerId)->count()
            + app(DeliveryManBalanceService::class)->countOfRidersNotClearInAnotherCurrency(sellerId: $sellerId);
    }

    /** An order of this seller's that is still on its way to a customer. */
    private function countOfOngoingOrders(int $sellerId): int
    {
        return Order::whereIn('order_status', ['pending', 'confirmed', 'out_for_delivery', 'processing'])
            ->where(['seller_is' => 'seller', 'seller_id' => $sellerId])
            ->count();
    }
}
