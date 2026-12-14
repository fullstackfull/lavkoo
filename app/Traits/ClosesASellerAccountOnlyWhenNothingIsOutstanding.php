<?php

namespace App\Traits;

use App\Models\Coupon;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\Seller;
use App\Models\SellerWallet;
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
     * Everything the closing takes with it: the seller's own coupons stop being offered, and their picture leaves the disk.
     *
     * The coupon deletion is v3's; v2 deleted the seller and left the coupons, so a closed shop's discount was still claimable at
     * checkout. The seller row is soft-deleted, which is what keeps an order's history readable (E-08).
     */
    protected function closeTheAccountOf(Seller $seller): void
    {
        Coupon::where(['coupon_bearer' => 'seller', 'seller_id' => $seller->id])->delete();
        ImageManager::delete('/seller/' . $seller['image']);
        $seller->delete();
    }

    /**
     * Commission owed against commission given -- and the question is answered 0 on the right-hand side whatever the books say.
     *
     * `seller_wallets` has no `admin_commission` column: the figures it carries are `commission_given`, `collected_cash` and the rest,
     * and no migration has ever added this one. Eloquent answers an undeclared attribute with null, the `?? 0` makes it zero, and a sum
     * of a non-negative column is never below zero -- so this question has refused nothing on either surface since it was written.
     * Which figure it should read, and in which direction, is a money question card #308 owns; it is kept exactly as v3 asked it so that
     * giving v2 the same three questions changes no answer anywhere.
     */
    private function adminCommissionIsCleared(int $sellerId): bool
    {
        $adminCommission = OrderTransaction::where(['seller_is' => 'seller', 'seller_id' => $sellerId])->sum('admin_commission') ?? 0;
        $sellerGivenToAdmin = SellerWallet::where('seller_id', $sellerId)->first()->admin_commission ?? 0;

        return $adminCommission >= $sellerGivenToAdmin;
    }

    /** A courier of this seller's who is still holding cash and carrying a balance. */
    private function countOfDeliveryMenNotClearWithTheSeller(int $sellerId): int
    {
        return DeliveryMan::whereHas('wallet', function ($query) {
            return $query->where('current_balance', '!=', 0)->where('cash_in_hand', '!=', 0);
        })->where('seller_id', $sellerId)->count();
    }

    /** An order of this seller's that is still on its way to a customer. */
    private function countOfOngoingOrders(int $sellerId): int
    {
        return Order::whereIn('order_status', ['pending', 'confirmed', 'out_for_delivery', 'processing'])
            ->where(['seller_is' => 'seller', 'seller_id' => $sellerId])
            ->count();
    }
}
