<?php

namespace App\Services\Admin\Reports;

use App\Models\Coupon;
use App\Models\Order;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\DiscountShares\WhoBoreTheDiscounts;
use App\Services\Settlement\DeliverySettlement;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class TransactionReportService
{
    public function getOrderTransactionListFormatedData($transactions): array
    {
        $transactionsTableData = [];
        $couponsByCode = ['' => null];
        $whoBore = app(WhoBoreTheDiscounts::class);
        $whoBore->read(collect(method_exists($transactions, 'items') ? $transactions->items() : $transactions)->pluck('order')->filter());
        foreach ($transactions as $key => $transaction) {
            if ($transaction?->order) {
                $this->giveTheCouponAlreadyFound(order: $transaction->order, couponsByCode: $couponsByCode);
                $shopName = $this->getShopName($transaction);
                $customer = $this->getCustomer($transaction);
                $customerId = $this->getCustomerId($transaction, $customer);
                $orderDetailsSumPrice = $transaction?->orderDetails[0]?->order_details_sum_price ?? 0;
                $orderDetailsSumDiscount = $transaction?->orderDetails[0]?->order_details_sum_discount ?? 0;
                $referAndEarnDiscount = $transaction?->order?->refer_and_earn_discount ?? 0;
                $couponDiscount = $this->getCouponDiscount($transaction);
                $setDiscount = $whoBore->asReported($transaction->order)[DiscountTerms::SET];
                $adminCouponDiscount = $this->getAdminCouponDiscount($transaction);
                $adminShippingDiscount = $this->getAdminShippingDiscount($transaction);
                $sellerCouponDiscount = $this->getSellerCouponDiscount($transaction);
                $sellerShippingDiscount = $this->getSellerShippingDiscount($transaction);
                // Whoever sold at the till bears what the cashier took off there, as the settlement books it.
                $tillDiscount = $transaction->order->whatTheCashierTookOff(goodsAfterTheirDiscounts: $orderDetailsSumPrice - $orderDetailsSumDiscount);
                $adminTillDiscount = $transaction['seller_is'] == 'admin' ? $tillDiscount : 0;
                $sellerTillDiscount = $transaction['seller_is'] == 'seller' ? $tillDiscount : 0;

                $netIncomes = $this->getNetIncomes($transaction);

                $firstItem = $this->getFirstItem($transactions);

                $transactionsTableData[$firstItem + $key] = [
                    'order_id' => $transaction['order_id'],
                    // A settlement is a settlement of ONE order, so the row carries what that order recorded its money in and the document
                    // prints every figure in it (D1-06). Copied from the order already loaded on the relation, so this costs no query. The
                    // row is a flat array by the time the document reads it, which is why these travel as values and not as the order.
                    'currency_code' => $transaction?->order?->currency_code,
                    'currency_rate' => $transaction?->order?->currency_rate,
                    'shop_name' => $shopName,
                    'is_guest' => $transaction?->order?->is_guest ?? 0,
                    'customer_id' => $customerId,
                    'customer_name' => $customer ? $customer?->f_name . ' ' . $customer?->l_name : ($transaction?->order?->is_guest ? translate('guest_customer') : translate('not_found')),
                    'total_product_amount' => $orderDetailsSumPrice,
                    'product_discount' => $orderDetailsSumDiscount,
                    'coupon_discount' => $transaction?->order?->discount_amount ?? 0,
                    'referral_discount' => $referAndEarnDiscount,
                    'discounted_amount' => $this->getDiscountAmount(
                        $orderDetailsSumPrice, $orderDetailsSumDiscount, $couponDiscount, $referAndEarnDiscount, $tillDiscount,
                    ),
                    'tax' => $transaction?->tax ?? 0,
                    'shipping_charge' => $transaction?->order?->shipping_cost ?? 0,
                    'order_amount' => $transaction?->order?->order_amount ?? 0,
                    'edit_due_amount' => $transaction?->order?->edit_due_amount ?? 0,
                    'edit_return_amount' => $transaction?->order?->edit_return_amount ?? 0,
                    'delivered_by' => $transaction?->delivered_by ?? '',
                    'deliveryman_incentive' =>  $this->getDeliveryManIncentive($transaction),
                    'admin_discount' => $this->getAdminDiscount($adminCouponDiscount, $adminShippingDiscount, $referAndEarnDiscount, $adminTillDiscount) + $setDiscount['platform'],
                    'vendor_discount' => $this->getVendorDiscount($sellerCouponDiscount, $sellerShippingDiscount, $sellerTillDiscount) + $setDiscount['shop'],
                    'admin_commission' => $transaction?->admin_commission ?? 0,
                    'admin_net_income' => $netIncomes['admin'],
                    'vendor_net_income' => $netIncomes['vendor'],
                    'payment_method' => $transaction?->payment_method ?? '',
                    'payment_status' => $transaction?->status ?? '',
                    'seller_is' => $transaction->seller_is ?? '',
                    'shipping_responsibility' => $transaction?->order?->shipping_responsibility ?? '',
                    'admin_coupon_discount' => $adminCouponDiscount,
                    'seller_coupon_discount' => $sellerCouponDiscount,
                    'admin_set_discount' => $setDiscount['platform'],
                    'seller_set_discount' => $setDiscount['shop'],
                ];
            }
        }
        return $transactionsTableData;
    }

    private function getShopName($transaction): string
    {
        return $transaction['seller_is'] == 'admin' ? getInHouseShopConfig(key: 'name') : ($transaction?->seller?->shop?->name ?? translate('not_found'));
    }

    private function getCustomer($transaction)
    {
        return !$transaction?->order?->is_guest && $transaction?->customer ? $transaction->customer : null;
    }

    private function getCustomerId($transaction, $customer): ?int
    {
        return !$transaction?->order?->is_guest && $customer ? $customer->id : null;
    }

    /**
     * A coupon is found once and handed to every later order that names it in the same letters. Loading them all beforehand would match the letters
     * exactly, where the database finds `eid10` under `EID10`.
     *
     * @param array<string, Coupon|null> $couponsByCode
     */
    private function giveTheCouponAlreadyFound(Order $order, array &$couponsByCode): void
    {
        $code = (string) $order->coupon_code;
        if ($order->relationLoaded('coupon')) {
            return;
        }
        if (array_key_exists($code, $couponsByCode)) {
            $order->setRelation('coupon', $couponsByCode[$code]);
        }
        $couponsByCode[$code] = $order->coupon;
    }

    private function getCouponDiscount($transaction): float
    {
        return isset($transaction->order->coupon) && $transaction->order->coupon->coupon_type != 'free_delivery' ? $transaction->order->discount_amount : 0;
    }

    private function getDiscountAmount($orderDetailsSumPrice, $orderDetailsSumDiscount, $couponDiscount, $referAndEarnDiscount, $tillDiscount): float
    {
        return $orderDetailsSumPrice - $orderDetailsSumDiscount - $couponDiscount - $referAndEarnDiscount - $tillDiscount;
    }

    private function getDeliveryManIncentive($transaction): float
    {
        return $transaction->order->delivery_type == 'self_delivery' && $transaction->order->delivery_man_id ? $transaction->order->deliveryman_charge : 0;
    }

    private function getAdminCouponDiscount($transaction): float
    {
        return $this->getCouponDiscountBorneBy($transaction, DiscountTerms::PLATFORM);
    }

    private function getAdminShippingDiscount($transaction): float
    {
        return ($transaction->order->free_delivery_bearer == 'admin' && $transaction->order->is_shipping_free) ? $transaction->order->extra_discount : 0;
    }

    private function getAdminDiscount($adminCouponDiscount, $adminShippingDiscount, $referAndEarnDiscount, $adminTillDiscount): float
    {
        return $adminCouponDiscount + $adminShippingDiscount + $referAndEarnDiscount + $adminTillDiscount;
    }

    private function getSellerCouponDiscount($transaction): float
    {
        return $this->getCouponDiscountBorneBy($transaction, DiscountTerms::SHOP);
    }

    private function getCouponDiscountBorneBy($transaction, string $party): float
    {
        return $transaction->order->discount_type == 'coupon_discount'
            ? app(WhoBoreTheDiscounts::class)->asReported($transaction->order)[DiscountTerms::COUPON][$party]
            : 0;
    }

    private function getSellerShippingDiscount($transaction): float
    {
        return ($transaction->order->free_delivery_bearer == 'seller' && $transaction->order->is_shipping_free) ? $transaction->order->extra_discount : 0;
    }

    private function getVendorDiscount($sellerCouponDiscount, $sellerShippingDiscount, $sellerTillDiscount): float
    {
        return $sellerCouponDiscount + $sellerShippingDiscount + $sellerTillDiscount;
    }

    /**
     * What a settled order left the platform and what it left the shop, as its delivery put it in the books: the two have between them what the customer paid,
     * less what a rider was given of it. {@see DeliverySettlement} is what moved the money.
     *
     * @return array{admin: float, vendor: float}
     */
    public function getNetIncomes($transaction): array
    {
        $order = $transaction->order;
        $commission = (float) $transaction['admin_commission'];
        $forTheRider = $this->isASelfDelivery($order) ? (float) $order->deliveryman_charge : 0.0;
        $shippedBy = $order->shipping_responsibility;

        if ($transaction['seller_is'] != 'seller') {
            return ['admin' => $transaction['order_amount'] + $commission - $forTheRider, 'vendor' => 0.0];
        }

        $referral = (float) ($order->refer_and_earn_discount ?? 0);
        $paidToTheShop = $this->getAdminCouponDiscount($transaction)
            + app(WhoBoreTheDiscounts::class)->asReported($order)[DiscountTerms::SET][DiscountTerms::PLATFORM];
        $deliveryOfThePlatform = $this->getDeliveryKeptByThePlatform($order);

        return [
            'admin' => $commission + $deliveryOfThePlatform - $paidToTheShop - $referral - ($shippedBy == 'inhouse_shipping' ? $forTheRider : 0),
            'vendor' => $transaction['order_amount'] - $commission - $deliveryOfThePlatform + $paidToTheShop
                + ($this->wasTheReferralLeftWithThePlatform($transaction) ? 0 : $referral) - ($shippedBy == 'sellerwise_shipping' ? $forTheRider : 0),
        ];
    }

    private function isASelfDelivery($order): bool
    {
        return empty($order->delivery_type) || $order->delivery_type == 'self_delivery';
    }

    /** What the customer or the shop paid the platform for carrying a shop's parcel, below nothing where the platform paid the shop for carrying it. */
    private function getDeliveryKeptByThePlatform($order): float
    {
        $paidByThePlatform = $order->is_shipping_free && $order->free_delivery_bearer == 'admin';
        if ($order->shipping_responsibility == 'inhouse_shipping') {
            return $paidByThePlatform ? 0 : $order->shipping_cost;
        }

        return $paidByThePlatform ? -$order->extra_discount : 0;
    }

    /** A shop that collected the money of its sale itself was made up for no referral discount, unless the order was placed with it on record. */
    private function wasTheReferralLeftWithThePlatform($transaction): bool
    {
        return $transaction->order->shipping_responsibility == 'sellerwise_shipping'
            && in_array($transaction['payment_method'], ['cash_on_delivery', 'offline_payment'])
            && !app(WhoBoreTheDiscounts::class)->isTheReferralRecorded($transaction->order);
    }

    private function getFirstItem($transactions): int
    {
        if ($transactions instanceof \Illuminate\Pagination\LengthAwarePaginator) {
            return $transactions->firstItem();
        }
        return 1;
    }
    public function getThisWeekOrderAmount($orders): array
    {
        $number = 6;
        $order_amount = [];
        $period = CarbonPeriod::create(Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek());
        $day_name = array();
        foreach ($period as $date) {
            $day_name[] = $date->format('l');
        }
        for ($inc = 0; $inc <= $number; $inc++) {
            $order_amount[$day_name[$inc]] = 0;
            foreach ($orders as $match) {
                if ($match['day'] == $day_name[$inc]) {
                    $order_amount[$day_name[$inc]] = $match['order_amount'];
                }
            }
        }
        return $order_amount;
    }
}
