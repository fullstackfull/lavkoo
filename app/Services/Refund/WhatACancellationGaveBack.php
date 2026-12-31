<?php

namespace App\Services\Refund;

use App\Services\Customer\WalletPosting;
use ArrayAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What cancelling an order has already paid back into its customer's wallet, read from the ledger (e:331).
 *
 * The status cannot answer this. An order that was cancelled, paid back, reopened and cancelled again is moved to `canceled` twice, and each
 * move is a claim nobody else holds, so the claim alone paid the order back twice. The ledger row is the one record that it was paid, and it
 * is found under either reference a cancellation can carry.
 *
 * `wallet_transactions` has no index on the customer or the reference, so this is a question for the three requests that need its answer and
 * for no other: one that is about to give money back, one that marks a refund request paid, and one that would make a CLOSED order live.
 */
final class WhatACancellationGaveBack
{
    private const TABLE = 'cancellation_returns';

    /**
     * The sum in the stored unit, or null when no cancellation of this order has paid anything. A caller that is about to pay on the answer
     * must hold the order's row already: as {@see CancellationRefund} does by moving the status, or through {@see forTheOrderHeld()}.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public function forOrder(array|ArrayAccess $order): ?float
    {
        $byHand = self::byHand($order['id']);

        if (!WhenACancellationRefundsTheWallet::hasAWalletToPay($order)) {
            return $byHand;
        }

        $credits = DB::table('wallet_transactions')
            ->where('user_id', $order['customer_id'])
            ->where('transaction_type', WalletPosting::ORDER_REFUND)
            ->whereIn('reference', WhenACancellationRefundsTheWallet::referencesOf($order['id']))
            ->pluck('credit');

        return $credits->isEmpty() ? $byHand : (float) $credits->sum() + (float) $byHand;
    }

    /** What a person gave back outside of the wallet and wrote down, or null where nobody did. */
    private static function byHand(int|string $orderId): ?float
    {
        if (!Schema::hasTable(self::TABLE)) {
            return null;
        }

        $amount = DB::table(self::TABLE)->where('order_id', $orderId)->whereIn('way', MoneyOwedAfterACancellation::GIVEN_BY_HAND)->value('amount');

        return $amount === null ? null : (float) $amount;
    }

    /**
     * The same answer for a caller that has not taken the order's row by moving its status, which is the refund desk.
     *
     * It takes the order's row first and only then looks, so whichever of the two came first is seen by the other: a cancellation that holds
     * the row is waited for and its credit found, and one that arrives later waits here and then finds what the desk paid. Two things are
     * the caller's to keep. It must be inside the transaction that pays, or the lock is gone before the money moves. And nothing may be READ
     * in that transaction before it: under REPEATABLE READ the first plain read fixes what the transaction can see, so a cancellation that
     * committed while this one was waiting would not be there. A conditional UPDATE, which is what every claim is, may come first.
     */
    public function forTheOrderHeld(int|string $orderId): ?float
    {
        $order = DB::table('orders')->where('id', $orderId)->lockForUpdate()->first(['id', 'customer_id', 'is_guest']);

        return $order === null ? null : $this->forOrder((array) $order);
    }
}
