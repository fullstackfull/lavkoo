<?php

namespace App\Services\DiscountShares;

use App\Models\Order;
use App\Models\OrderDiscountReturn;
use App\Models\OrderDiscountShare;
use App\Models\VendorLedgerEntry;
use App\Services\Marketplace\SellerMoney;
use App\Services\Marketplace\VendorLedger;
use App\Services\Settlement\WalletDeltas;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Takes back, on a refund, the part of a discount that belongs to what was returned, from whoever was paid it and by the shares the order was placed with.
 *
 * The customer gets back what they paid. The shop gives that back, and it was paid more: the platform had made up for the part of the discount it bears. That
 * goes back to the platform with the goods, so a sale returned whole costs the platform none of the discount and the shop keeps none of it. What the shop bore
 * itself needs no money moved, because it never had it, and is written beside the other.
 *
 * A referral discount goes back the same way for an order that has it on record. The ledger holds a line at its price before that discount, so there it is a part
 * of what the refund itself takes off ({@see \App\Services\Refund\TheCommissionOfARefund}).
 *
 * Whatever is returned in parts comes to the share and to no more: each part is settled in whole coins and the last one takes what is left.
 */
class DiscountSharesOfARefund
{
    public function __construct(
        private readonly OrderDiscountShares $shares,
        private readonly SellerMoney $money,
        private readonly VendorLedger $ledger,
    ) {
    }

    /** Called in the transaction of the refund, once its payment is written. */
    public function takeBack(?Order $order, object $refund): void
    {
        $shares = $order === null ? collect() : $this->shares->inForceOfTheLine(orderDetailsId: $refund['order_details_id']);
        if ($shares->isEmpty()) {
            return;
        }

        $refundable = (float) OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $refund['order_details_id'])['total_refundable_amount'];
        $isTheLast = $refundable <= 0 || $this->refundedOfTheLine(refund: $refund) >= $refundable - $this->money->slackOf($order->currency_code);
        $part = $isTheLast ? 1.0 : (float) $refund['amount'] / $refundable;

        $toThePlatform = 0.0;
        foreach ($shares as $share) {
            $toThePlatform += $this->takeBackOfAShare(order: $order, share: $share, refund: $refund, part: $part, isTheLast: $isTheLast)->platform_amount;
        }

        if ($order->seller_is === 'seller') {
            $this->takeOffTheWallet(order: $order, amount: $toThePlatform);
            $this->takeOffTheLedger(order: $order, refund: $refund, part: $part, isTheLast: $isTheLast);
        }
    }

    private function takeBackOfAShare(Order $order, OrderDiscountShare $share, object $refund, float $part, bool $isTheLast): OrderDiscountReturn
    {
        $before = OrderDiscountReturn::query()->where('order_discount_share_id', $share->id)->where('refund_request_id', '!=', $refund['id'])->lockForUpdate()->get();
        $of = fn (string $party): float => $this->partOf(
            whole: $share->{$party}, already: (float) $before->sum($party), part: $part, isTheLast: $isTheLast, currency: $order->currency_code,
        );

        return OrderDiscountReturn::query()->firstOrCreate(
            ['refund_request_id' => $refund['id'], 'order_discount_share_id' => $share->id],
            [
                'order_id' => $order->id, 'order_details_id' => $share->order_details_id,
                'platform_amount' => $of('platform_amount'), 'shop_amount' => $of('shop_amount'),
            ],
        );
    }

    private function partOf(float $whole, float $already, float $part, bool $isTheLast, ?string $currency): float
    {
        $left = round(max(0.0, $whole - $already), 12);

        return $isTheLast ? $left : min($left, $this->money->shown(amount: $whole * $part, currency: $currency));
    }

    private function refundedOfTheLine(object $refund): float
    {
        return (float) DB::table('refund_transactions')->where('order_details_id', $refund['order_details_id'])->sum('amount');
    }

    /** Only what the delivery paid the shop: an order that was never settled left nothing in the wallet to take back. */
    private function takeOffTheWallet(Order $order, float $amount): void
    {
        $wasPaid = DB::table('transactions')
            ->where(['order_id' => $order->id, 'paid_by' => 'admin'])
            ->whereIn('payment_for', ['coupon_discount', 'set_discount', 'referral_discount'])
            ->exists();
        if (!$wasPaid || $amount <= 0) {
            return;
        }

        $shop = new WalletDeltas();
        $shop->add('total_earning', -$amount);
        $shop->applyTo(DB::table('seller_wallets')->where('seller_id', $order->seller_id));
    }

    /** The same on the seller's ledger, off what the line holds there, in the currency and the company of the sale it belongs to. */
    private function takeOffTheLedger(Order $order, object $refund, float $part, bool $isTheLast): void
    {
        if (!Schema::hasTable('vendor_ledger_entries')) {
            return;
        }

        $paid = $this->shares->onTheLedgerOf(sellerId: $order->seller_id, orderDetailsId: $refund['order_details_id']);
        $first = $paid->first();
        if ($first === null) {
            return;
        }

        $refundsOfTheLine = DB::table('refund_requests')->where('order_details_id', $refund['order_details_id'])->pluck('id')->map(strval(...));
        $already = VendorLedgerEntry::query()->forSeller($order->seller_id)
            ->where(['entry_type' => VendorLedgerEntry::TYPE_DISCOUNT_SHARE, 'reference_type' => 'refund_order_details'])
            ->whereIn('reference_id', $refundsOfTheLine)
            ->get();
        $whole = round($paid->sum('credit') - $paid->sum('debit'), 4);
        $left = round($whole - $already->sum('debit') + $already->sum('credit'), 4);
        $amount = $isTheLast ? $left : $this->money->kept(amount: $whole * $part, currency: $first->currency);
        $amount = $whole >= 0 ? min($left, $amount) : max($left, $amount);
        if ($amount == 0) {
            return;
        }

        $this->ledger->record(
            sellerId: $order->seller_id,
            entryType: VendorLedgerEntry::TYPE_DISCOUNT_SHARE,
            credit: max(0, -$amount),
            debit: max(0, $amount),
            status: VendorLedgerEntry::STATUS_AVAILABLE,
            referenceType: 'refund_order_details',
            referenceId: $refund['id'],
            description: 'Discount of the platform on refund of line #' . $refund['order_details_id'],
            currency: $first->currency,
            legalEntityId: $this->ledger->companyOfEntry(entryId: $first->id),
        );
    }
}
