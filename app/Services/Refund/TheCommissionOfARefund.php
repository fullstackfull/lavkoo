<?php

namespace App\Services\Refund;

use App\Models\AdminWallet;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderItemCommission;
use App\Models\RefundTransaction;
use App\Services\DiscountShares\OrderDiscountShares;
use App\Services\Marketplace\PlatformWalletChain;
use App\Services\Marketplace\SellerMoney;
use App\Services\Settlement\WalletDeltas;
use App\Utils\OrderManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gives a shop's wallet back the commission of what was refunded, and takes the same amount off what the platform earned.
 *
 * The delivery of an order pays the shop what was sold less the commission. Its refund takes off the whole of what the customer gets, so without this the shop
 * is left paying commission on goods it took back. The seller ledger has always given that commission back
 * ({@see \App\Services\Marketplace\RefundReversalService}).
 *
 *   gcc.refunds.the_shop_gets_the_commission_back = false   the default: the wallet gets none back
 *   gcc.refunds.the_shop_gets_the_commission_back = true    the wallet gets back what its ledger does
 *
 * What the wallet was charged is the ORDER's commission. Every line that is sold carries a part of it, whether or not anything is recorded of the line, and a
 * refund gives back the part of its own line. The refund that returns the last of the money paid for the goods gives back all that is left, so the whole sale
 * refunded leaves the wallet where it was before it.
 *
 * A refund paid while the setting was off gave nothing back, and its part stays with the platform: no later refund makes up for it.
 *
 * An order that was charged no commission, or that never paid the shop, gives none back.
 */
final class TheCommissionOfARefund
{
    public const SETTING = 'gcc.refunds.the_shop_gets_the_commission_back';

    private const TABLE = 'refund_transactions';

    /** Null for a refund the setting was off for, and 0 for one it was on for that had nothing to give back. */
    private const COLUMN = 'commission_given_back';

    public function __construct(private readonly SellerMoney $money, private readonly OrderDiscountShares $discountShares)
    {
    }

    /**
     * What the ledger is told of this refund: how much of what the line earned its shop goes back, and how much of the line's price the platform paid.
     *
     * The ledger holds a line at its price. A coupon the shop bears came off what the customer paid and so off what they get back, and the shop never had it:
     * the refund takes it off the ledger with the rest. A discount the platform bears was paid to the shop, and a refund leaves it there.
     *
     * An order whose discounts are recorded holds its line at what the customer paid for it, and the platform's part beside it: that part goes back by itself
     * ({@see \App\Services\DiscountShares\DiscountSharesOfARefund}).
     *
     * A referral discount is not beside the line but in its price, and goes back with the line where the order has it on record.
     *
     * While the setting is off the ledger is told the refund itself, as it always was, and beside it the part of a recorded referral discount.
     *
     * @return array{refundedAmount: float, paidForByThePlatform: float}
     */
    public function onTheLedger(?Order $order, object $refund): array
    {
        if (!$this->isOnFor(order: $order)) {
            return [
                'refundedAmount' => $refund['amount'] + $this->recordedReferralDiscountOf(order: $order, refund: $refund),
                'paidForByThePlatform' => 0.0,
            ];
        }

        $line = OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $refund['order_details_id']);
        $held = $this->heldInTheBooks(orderDetailsId: $refund['order_details_id'], line: $line);
        $couponOfThePlatform = $order->coupon_discount_bearer === 'inhouse' && !$this->discountShares->areRecordedOf(orderId: $order->id) ? $line['coupon_discount'] : 0;
        $referralLeftWithTheShop = $this->discountShares->isTheReferralRecordedOf(orderId: $order->id) ? 0 : $line['referral_discount'];
        $byThePlatform = $this->money->kept(amount: $couponOfThePlatform + $referralLeftWithTheShop, currency: $order->currency_code);

        return [
            'refundedAmount' => $this->partReturned(refunded: (float) $refund['amount'], refundable: $line['total_refundable_amount'])
                * ($held - $byThePlatform),
            'paidForByThePlatform' => $byThePlatform,
        ];
    }

    /** The part of the referral discount that belongs to what is returned, for an order placed with it on record. */
    private function recordedReferralDiscountOf(?Order $order, object $refund): float
    {
        if ($order === null || !$this->discountShares->isTheReferralRecordedOf(orderId: $order->id)) {
            return 0.0;
        }

        $line = OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $refund['order_details_id']);

        return $line['referral_discount'] * $this->partReturned(refunded: (float) $refund['amount'], refundable: $line['total_refundable_amount']);
    }

    public function giveBack(?Order $order, RefundTransaction $refund): void
    {
        if (!$this->isOnFor(order: $order)) {
            return;
        }

        $amount = $this->wasCharged(order: $order) ? $this->ofThisRefund(order: $order, refund: $refund) : 0.0;
        DB::table(self::TABLE)->where('id', $refund->id)->update([self::COLUMN => $amount]);

        if ($amount > 0) {
            $this->moveTheWallets(order: $order, amount: $amount);
        }
    }

    private function isOnFor(?Order $order): bool
    {
        return config(self::SETTING) === true && $order?->seller_is === 'seller' && Schema::hasColumn(self::TABLE, self::COLUMN);
    }

    private function wasCharged(Order $order): bool
    {
        return (float) $order->admin_commission > 0
            && DB::table('order_transactions')->where(['order_id' => $order->id, 'status' => 'disburse'])->exists();
    }

    private function ofThisRefund(Order $order, RefundTransaction $refund): float
    {
        $lines = $this->whatEachLineCarries(order: $order);
        $refunds = DB::table(self::TABLE)->where('order_id', $order->id)->lockForUpdate()->get(['id', 'order_details_id', 'amount', self::COLUMN]);
        $partOf = fn (object $one): float => isset($lines[$one->order_details_id])
            ? $lines[$one->order_details_id]['commission']
                * $this->partReturned(refunded: (float) $one->amount, refundable: $lines[$one->order_details_id]['refundable'])
            : 0.0;

        $settled = $refunds->where('id', '!=', $refund->id)->sum(static fn (object $earlier): float => (float) ($earlier->{self::COLUMN} ?? $partOf($earlier)));
        $left = max(0.0, (float) $order->admin_commission - $settled);
        $isTheLast = (float) $refunds->sum('amount') >= $lines->sum('refundable') - $this->money->slackOf($order->currency_code);

        return $this->money->kept(
            amount: $isTheLast ? $left : min($left, $partOf($refunds->firstWhere('id', $refund->id))),
            currency: $order->currency_code,
        );
    }

    /**
     * The part of the order's commission each line that is sold carries, beside what the line gives back when it is returned.
     *
     * The commission recorded for the lines says how it was charged, a rate of its own for each. It is asked only where it is recorded for every line at what the
     * line is sold for now: an edit can change a line or add one with nothing recorded of it, and what is recorded then says nothing of the order. The commission
     * is shared by the price of the goods there.
     *
     * @return Collection<int, array{refundable: float, commission: float}> by the id of the line
     */
    private function whatEachLineCarries(Order $order): Collection
    {
        $charged = (float) $order->admin_commission;
        $slack = $this->money->slackOf($order->currency_code);
        $lines = OrderDetail::query()->where('order_id', $order->id)->pluck('id')->mapWithKeys(function (int $id): array {
            $line = OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $id);

            return [$id => ['sold' => $this->heldInTheBooks(orderDetailsId: $id, line: $line), 'refundable' => (float) $line['total_refundable_amount']]];
        });

        $recorded = OrderItemCommission::query()->whereIn('order_details_id', $lines->keys())->get()->keyBy('order_details_id');
        $commissionOfTheLines = (float) $recorded->sum('commission_amount');
        $isRecordedAsSold = $commissionOfTheLines > 0 && $lines->every(
            static fn (array $line, int $id): bool => isset($recorded[$id]) && abs($recorded[$id]->commissionable_amount - $line['sold']) < $slack,
        );
        // Commissions rounded line by line do not add up to the last decimal of the order's, and are the order's all the same.
        $scale = $isRecordedAsSold && abs($commissionOfTheLines - $charged) >= $slack ? $charged / $commissionOfTheLines : 1;
        $sold = $lines->sum('sold');

        return $lines->map(static fn (array $line, int $id): array => [
            'refundable' => $line['refundable'],
            'commission' => match (true) {
                $isRecordedAsSold => $scale * $recorded[$id]->commission_amount,
                $sold > 0 => $charged * $line['sold'] / $sold,
                default => 0.0,
            },
        ]);
    }

    /** @param array<string, mixed> $line */
    private function heldInTheBooks(int|string $orderDetailsId, array $line): float
    {
        return $this->discountShares->lineInTheBooks(orderDetailsId: $orderDetailsId, lineAmount: (float) ($line['sub_total'] - $line['tax']))['sold'];
    }

    private function partReturned(float $refunded, float $refundable): float
    {
        return $refundable > 0 ? min(1.0, $refunded / $refundable) : 0.0;
    }

    /**
     * Cash the shop collected itself never went through its earnings, and neither did the commission on it: that is only counted as given, so it is only
     * counted back.
     */
    private function moveTheWallets(Order $order, float $amount): void
    {
        $collectedByTheShop = $order->payment_method === 'cash_on_delivery' && $order->shipping_responsibility === 'sellerwise_shipping';

        $platform = new WalletDeltas();
        $platform->add('commission_earned', -$amount);
        $platform->applyTo(DB::table('admin_wallets')->where(
            'id',
            PlatformWalletChain::ofTheOrder(order: $order)->rowOf(AdminWallet::query()->where('admin_id', PlatformWalletChain::PLATFORM_ADMIN_ID))?->id,
        ));

        $shop = new WalletDeltas();
        $shop->add('commission_given', -$amount);
        $shop->add('total_earning', $collectedByTheShop ? 0 : $amount);
        $shop->applyTo(DB::table('seller_wallets')->where('seller_id', $order->seller_id));
    }
}
