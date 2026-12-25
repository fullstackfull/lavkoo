<?php

namespace App\Services\Settlement;

use App\Models\AdminWallet;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Services\Marketplace\PlatformWalletChain;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the platform holds of an order that was paid in advance, between its checkout and its delivery: the order's part of `admin_wallets.pending_amount`.
 *
 * The checkout puts the whole amount there and writes the order's row of `order_transactions` on `hold`. The delivery takes out what the order is worth by
 * then and pays the shop for the goods that are left ({@see DeliverySettlement}). So an edit that changes what the order is worth in between has to change what
 * is held by the same amount, whoever records it: a due that was paid is added, a return that was given is taken out, and so is what a cancellation pays back.
 * Anything else leaves the difference pending for ever, and a return taken from the shop as well charges the shop for money it was never given.
 *
 * An order that is not held moves nothing here: cash on delivery and a bank transfer were never put there, and a delivery that was booked has taken all of it.
 */
final class MoneyHeldUntilDelivery
{
    private const HELD = 'hold';

    public function add(Order $order, string|float $amount): void
    {
        if ($this->isHeld(order: $order)) {
            $this->platformsRow(order: $order)->increment('pending_amount', $amount);
        }
    }

    public function take(Order $order, string|float $amount): void
    {
        if ($this->isHeld(order: $order)) {
            $this->platformsRow(order: $order)->decrement('pending_amount', $amount);
        }
    }

    /** Read past the scope that hides another country's rows from an employee: a row that is hidden is not a row that was never written. */
    private function isHeld(Order $order): bool
    {
        return OrderTransaction::query()->withoutGlobalScopes()->where(['order_id' => $order->id, 'status' => self::HELD])->exists();
    }

    private function platformsRow(Order $order): Builder
    {
        return PlatformWalletChain::ofTheOrder(order: $order)->narrow(AdminWallet::query()->where(['admin_id' => PlatformWalletChain::PLATFORM_ADMIN_ID]));
    }
}
