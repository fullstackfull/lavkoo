<?php

namespace App\Services\Referral;

use App\Models\Order;
use App\Models\ReferralRewardGrant;
use App\Models\User;
use App\Models\WalletTransaction;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pays a first-order referral reward at most once per (referee, beneficiary).
 *
 * Every referral writer hands its own credit call to creditOnce(), so the amount each path computes is unchanged.
 * The grant row and the wallet credit commit or roll back together, and the unique index on the grant row, not a
 * status check, decides the single winner across writers, repeated deliveries and concurrent requests.
 *
 * Whether a delivery is the referee's FIRST is asked here too, by the five writers that used to count the orders
 * themselves, and by the checkout that decides whether the referee may still take their own discount (A2-10).
 */
class ReferralRewardService
{
    private const GRANTS_TABLE = 'referral_reward_grants';

    /**
     * @param Closure(): (bool|WalletTransaction) $credit the path's existing wallet writer call
     * @return bool|WalletTransaction false when the reward was already granted or the writer credited nothing
     */
    public function creditOnce(int|string $refereeId, int|string $beneficiaryId, int|string $orderId, Closure $credit): bool|WalletTransaction
    {
        if (!Schema::hasTable(self::GRANTS_TABLE)) {
            return $credit();
        }

        return DB::transaction(function () use ($refereeId, $beneficiaryId, $orderId, $credit): bool|WalletTransaction {
            // Serialises referral credits to this beneficiary. Other wallet writers do not take this lock.
            User::whereKey($beneficiaryId)->lockForUpdate()->value('id');

            $grantKey = ['referee_id' => $refereeId, 'beneficiary_id' => $beneficiaryId];
            $inserted = ReferralRewardGrant::insertOrIgnore($grantKey + ['order_id' => $orderId, 'created_at' => now(), 'updated_at' => now()]);
            if ($inserted === 0) {
                return false;
            }

            $walletTransaction = $credit();
            if ($walletTransaction === false) {
                ReferralRewardGrant::where($grantKey)->delete();

                return false;
            }

            if ($walletTransaction instanceof WalletTransaction) {
                ReferralRewardGrant::where($grantKey)->update(['wallet_transaction_id' => $walletTransaction->id]);
            }

            return $walletTransaction;
        });
    }

    /**
     * Whether the delivery being settled is the referee's first: exactly one of THEIR OWN orders is delivered and paid for.
     *
     * The five writers of this reward each counted it themselves, by `customer_id` alone. A guest checkout files its order under an id
     * from `guest_users`' own auto-increment counter, which starts at 1 exactly as the customers' does, so a stranger's guest order
     * raised the count to two and the reward was never paid -- silently, because every writer treats "not the first order" as nothing to
     * do. `Order::ownedByCustomer()` is the one place that knows the difference.
     */
    public function isTheCustomersFirstDeliveredOrder(int|string $customerId): bool
    {
        return $this->deliveredAndPaidOrdersOf(customerId: $customerId)->count() === 1;
    }

    /**
     * Whether the customer has yet to have an ordinary order delivered, which is what the referee's own discount asks at checkout.
     *
     * A different question from the one above and asked at a different moment -- before the order exists, rather than as it is
     * delivered -- over the same orders, and `order_type` because a discount is for an ordinary purchase.
     */
    public function customerHasNoDeliveredOrderYet(int|string $customerId): bool
    {
        return !$this->deliveredAndPaidOrdersOf(customerId: $customerId)->where('order_type', 'default_type')->exists();
    }

    private function deliveredAndPaidOrdersOf(int|string $customerId): Builder
    {
        return Order::ownedByCustomer(customerId: $customerId)
            ->where('order_status', 'delivered')
            ->where('payment_status', 'paid');
    }
}
