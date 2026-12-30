<?php

namespace App\Services\Refund;

use App\Events\OrderChangedStatus;
use App\Services\Fulfillment\OrderEligibility;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The claims that decide who pays a refund, a return amount or a cancellation, and who credits the points of a delivery (RF-01, RF-03,
 * RF-04, IDEM-08).
 *
 * Each of those four handlers read a row, saw that the money had not been paid yet, and then paid it. Two requests that arrive together
 * both read the same row before either writes, so both pay: the wallet is credited twice for one refund, a return amount is given back
 * twice, a cancelled point-of-sale order is refunded twice, the points of one delivery are credited twice. A read is not a claim.
 *
 * A claim is one conditional UPDATE. It moves the row out of the state that allows the payment, and it says how many rows it moved: one
 * means this request owns the payment, none means somebody else already does. The row itself is the lock, so the second request waits for
 * the first to commit and then finds nothing to claim — no table, no setting and no new column is needed for it.
 *
 * Every claim must be made inside the transaction that pays, so that a payment which fails gives the claim back. A claim outside one
 * leaves a refund nobody paid.
 */
final class RefundClaims
{
    /** The state a refund request is in once it has been paid, and the one a delivery's reward is in once its points are credited. */
    private const REFUNDED = 'refunded';

    /** Who decided a request, as `change_by` names an administrator. */
    private const THE_PLATFORM = 'admin';

    /**
     * Claims the right to pay this refund by moving it to `refunded`. False when it is already there, whoever put it there.
     *
     * The status is written here rather than with the rest of the refund's fields at the end of the handler, because it IS the claim: a
     * handler that paid first and wrote the status afterwards is the handler that pays twice.
     */
    public function claimRefunded(int|string $refundId): bool
    {
        return DB::table('refund_requests')
            ->where('id', $refundId)
            ->where('status', '!=', self::REFUNDED)
            ->update(['status' => self::REFUNDED, 'updated_at' => now()]) === 1;
    }

    /**
     * Holds a refund request while a word other than `refunded` is written on it. False when it was paid since it was read, and, for a shop,
     * when the platform has decided it: a word written over a paid request opens it to be paid again.
     */
    public function holdForADecision(int|string $refundId, bool $byTheShop): bool
    {
        $request = DB::table('refund_requests')->where('id', $refundId)->lockForUpdate()->first(['status', 'change_by']);

        return $request !== null && $request->status !== self::REFUNDED && !($byTheShop && $request->change_by === self::THE_PLATFORM);
    }

    /** Claims an order line for the one refund request it may have, by marking it asked for. False when a request was filed on it already. */
    public function claimLineForARequest(int|string $orderDetailsId): bool
    {
        return DB::table('order_details')
            ->where('id', $orderDetailsId)
            ->where('refund_request', 0)
            ->update(['refund_request' => 1, 'updated_at' => now()]) === 1;
    }

    /** Claims the cancellation a customer may make alone, of a cash order nobody has taken up. False when it left `pending` since it was read. */
    public function claimCancellationByItsCustomer(int|string $orderId): bool
    {
        $isClaimed = DB::table('orders')
            ->where('id', $orderId)
            ->where('order_status', 'pending')
            ->where('payment_method', 'cash_on_delivery')
            ->update(['order_status' => 'canceled', 'updated_at' => now()]) === 1;
        if ($isClaimed) {
            OrderChangedStatus::tell(orderId: $orderId, status: 'canceled', previous: 'pending');
        }

        return $isClaimed;
    }

    /**
     * Claims the return amount an order owes by zeroing it, which is what paying it does anyway. False when the amount is no longer the
     * one the operator saw, which covers a second submission of the same screen and an amount changed in between.
     */
    public function claimReturnAmount(int|string $orderId, string|float $amount): bool
    {
        return DB::table('orders')
            ->where('id', $orderId)
            ->where('edit_return_amount', $amount)
            ->update(['edit_return_amount' => 0, 'updated_at' => now()]) === 1;
    }

    /**
     * Claims an order's move to a status by making it, so that whatever the move pays for is paid once. False when the order is already in
     * that status.
     *
     * @param array<string, mixed> $andSet columns the move writes along with the status, in the same statement, because a column written
     *                                     after the claim is a column the loser of the claim writes too
     * @param string|null $readAs the status the caller read before it asked whether the order may move. Given one, a move to a live status is
     *                            false as well when the order was closed after that reading, because the answer the caller got was about an
     *                            order that no longer stands there: a cancellation may have paid it back in between
     * @param array<string, mixed> $onlyWhile what the row has to hold for the move to be made, asked in the statement that makes it
     */
    public function claimOrderStatus(int|string $orderId, string $status, array $andSet = [], ?string $readAs = null, array $onlyWhile = []): bool
    {
        $wouldRevive = $readAs !== null && !in_array($status, OrderEligibility::CLOSED_STATUSES, true);

        $isClaimed = DB::table('orders')
            ->where('id', $orderId)
            ->where('order_status', '!=', $status)
            ->where($onlyWhile)
            ->when($wouldRevive, static fn (Builder $orders): Builder => $orders->where(static fn (Builder $unmoved): Builder => $unmoved
                ->where('order_status', $readAs)
                ->orWhereNotIn('order_status', OrderEligibility::CLOSED_STATUSES)))
            ->update($andSet + ['order_status' => $status, 'updated_at' => now()]) === 1;
        if ($isClaimed) {
            OrderChangedStatus::tell(orderId: $orderId, status: $status, previous: $readAs);
        }

        return $isClaimed;
    }

    /** Claims the reward of a delivered order line by marking it delivered. False when its points have already been credited. */
    public function claimRewardDelivered(int|string $rewardId): bool
    {
        return DB::table('order_details_rewards')
            ->where('id', $rewardId)
            ->where('reward_delivered', '!=', 1)
            ->update(['reward_delivered' => 1, 'updated_at' => now()]) === 1;
    }
}
