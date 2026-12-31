<?php

namespace App\Services\Settlement;

use App\Models\AdminWallet;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\Shop;
use App\Models\WalletTransaction;
use App\Services\Marketplace\PlatformWalletChain;
use App\Services\Money\MoneyRules;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;

/**
 * A sale at a shop's till that its customer paid from their wallet: the platform holds that money, and owes it to the shop.
 *
 *   off, the default   the till records nothing owed, and the shop is not paid for the sale
 *   on                 the till records it as a website order paid in advance is recorded, and it is settled as one
 *
 * The owner decides it with the money rules of the panel ({@see MoneyRules::A_WALLET_SALE_IS_OWED_TO_THE_SHOP}). The setting is asked in one place, when the sale is written. The row that is written then is what everything after it goes by, so a sale recorded as owed is
 * paid, refunded and cancelled as one whatever the setting says later, and a sale that was not is never made one afterwards.
 *
 * A sale with no such row never paid the shop, and the platform still holds what the customer paid. So its refund is the platform's to bear, which no setting
 * decides. {@see \App\Console\Commands\WalletSalesOwedToShopsCommand} lists what is owed for those.
 *
 * No commission is taken: no till charges one, and the settlement reads the order's own.
 */
final class AWalletSaleAtAShopsTill
{
    public const SETTING = 'gcc.pos.a_wallet_sale_is_owed_to_the_shop';

    /** The money of a sale that was cancelled went back to the customer, so there is nothing left to pay out. */
    public const CLOSED = 'canceled';

    private const HELD = 'hold';

    private const PAID_OUT = 'disburse';

    /** What the tills write. The checkouts write another word, and their orders have their row already. */
    private const PAID_WITH = 'wallet';

    public function __construct(private readonly DeliverySettlement $settlement)
    {
    }

    /**
     * Records what the platform took for this sale as owed to the shop, and settles it where the goods were handed over at the counter: no later change of
     * status comes to do it. Called in the transaction that debited the wallet, after the order and its currency are written.
     */
    public function record(int|string $orderId, WalletTransaction $debit): void
    {
        if (!MoneyRules::isOn(rule: MoneyRules::A_WALLET_SALE_IS_OWED_TO_THE_SHOP)) {
            return;
        }

        $order = Order::query()->findOrFail($orderId);
        $taken = min((float) $order->order_amount, (float) $debit->debit);
        if (!self::isOne($order) || $taken <= 0) {
            return;
        }

        $this->writeWhatIsHeld(order: $order, taken: $taken);

        if ($order->order_status === 'delivered') {
            $this->settlement->settle(order: $order, receivedBy: 'admin');
        }
    }

    private function writeWhatIsHeld(Order $order, float $taken): void
    {
        DB::table('order_transactions')->insert([
            'transaction_id' => OrderManager::generateUniqueOrderID(),
            'customer_id' => $order->customer_id,
            'seller_id' => $order->seller_id,
            'shop_id' => Shop::query()->where(['author_type' => 'vendor', 'seller_id' => $order->seller_id])->value('id'),
            'seller_is' => $order->seller_is,
            'order_id' => $order->id,
            'order_amount' => $taken,
            'seller_amount' => $taken - (float) $order->admin_commission,
            'admin_commission' => $order->admin_commission ?? 0,
            'received_by' => 'admin',
            'status' => self::HELD,
            'delivery_charge' => 0,
            'tax' => $order->total_tax_amount ?? 0,
            'delivered_by' => 'admin',
            'payment_method' => $order->payment_method,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(OrderStorefrontSnapshot::class)->stampMoneyRows(table: 'order_transactions', orderId: $order->id);

        OrderManager::getCheckOrCreateAdminWallet(order: $order);
        $this->addToTheMoneyHeld(order: $order, amount: $taken);
    }

    /**
     * What a refund of this order takes out of the shop's earnings.
     *
     * Nothing for a sale from a wallet that never paid the shop, or that a cancellation has taken back from it. For one that did pay it, at most what is left
     * of what it paid. Any other order is as it was: the whole refund.
     */
    public function whatTheShopPaysOfARefund(?Order $order, float $refunded): float
    {
        if ($order === null || !self::isOne($order)) {
            return $refunded;
        }

        return $this->isBorneByThePlatform(order: $order)
            ? 0.0
            : min($refunded, $this->leftWithTheShop(order: $order, sale: $this->saleOf($order)));
    }

    public function isBorneByThePlatform(Order $order): bool
    {
        return self::isOne($order) && in_array($this->saleOf($order)?->status, [null, self::CLOSED], true);
    }

    /**
     * A cancelled sale is paid to nobody. Before the goods went out what is held is let go; after that the shop has been paid, and gives back what is left of
     * it. The customer's wallet is the cancellation's own to credit ({@see \App\Services\Refund\CancellationRefund}), in the same transaction.
     */
    public function closeForACancellation(Order $canceled): void
    {
        if (!self::isOne($canceled)) {
            return;
        }

        $sale = OrderTransaction::query()->withoutGlobalScopes()->where('order_id', $canceled->id)->lockForUpdate()->first();
        if ($sale === null || $sale->status === self::CLOSED) {
            return;
        }

        $isPaidOut = $sale->status === self::PAID_OUT;
        $shop = new WalletDeltas();
        // A refund given before the sale was paid out came out of the shop's other earnings, and there is no sale left to pay it back from.
        $shop->add('total_earning', $isPaidOut ? -$this->leftWithTheShop(order: $canceled, sale: $sale) : $this->givenBackByTheShop(order: $canceled));
        $shop->applyTo(DB::table('seller_wallets')->where('seller_id', $canceled->seller_id));

        if (!$isPaidOut) {
            $this->addToTheMoneyHeld(order: $canceled, amount: -(float) $sale->order_amount);
        }

        $sale->forceFill(['status' => self::CLOSED])->save();
    }

    /** A counter sale of a shop's, paid out of the wallet of a customer who has one. */
    private static function isOne(Order $order): bool
    {
        return $order->isACounterSale()
            && $order->seller_is === 'seller'
            && $order->payment_method === self::PAID_WITH
            && (int) $order->customer_id !== 0;
    }

    /** Read past the scope that hides another country's rows from an employee: a sale that is hidden is not a sale that was never recorded. */
    private function saleOf(Order $order): ?OrderTransaction
    {
        return OrderTransaction::query()->withoutGlobalScopes()->where('order_id', $order->id)->first();
    }

    private function leftWithTheShop(Order $order, OrderTransaction $sale): float
    {
        return max(0.0, (float) $sale->order_amount - $this->givenBackByTheShop(order: $order));
    }

    private function givenBackByTheShop(Order $order): float
    {
        return (float) DB::table('refund_transactions')->where(['order_id' => $order->id, 'paid_by' => 'seller'])->sum('amount');
    }

    private function addToTheMoneyHeld(Order $order, float $amount): void
    {
        PlatformWalletChain::ofTheOrder(order: $order)
            ->narrow(AdminWallet::query()->where('admin_id', PlatformWalletChain::PLATFORM_ADMIN_ID))
            ->increment('pending_amount', $amount);
    }
}
