@use('App\Services\Admin\Reports\TransactionReportService')
@use('App\Services\DiscountShares\WhoBoreTheDiscounts')
@php
    $order = $transaction->order;
    $written = static fn (mixed $sum): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $sum), currencyCode: getCurrencyCode());

    $goods = $transaction->orderDetails->sum(fn ($line) => $line->price * $line->qty);
    $goodsAfterTheirDiscounts = $goods - $transaction->order_details_sum_discount;
    $tillDiscount = $order->whatTheCashierTookOff(goodsAfterTheirDiscounts: $goodsAfterTheirDiscounts);
    $couponOffTheGoods = isset($order->coupon) && $order->coupon->coupon_type != 'free_delivery' ? $order->discount_amount : 0;

    $borne = app(WhoBoreTheDiscounts::class)->of(order: $order);
    $adminCouponDiscount = $borne['set']['platform'] + ($order->discount_type == 'coupon_discount' ? $borne['coupon']['platform'] : 0);
    $adminShippingDiscount = $order->free_delivery_bearer == 'admin' && $order->is_shipping_free ? $order->extra_discount : 0;
    $vendorCouponDiscount = $borne['set']['shop'] + ($order->discount_type == 'coupon_discount' ? $borne['coupon']['shop'] : 0);
    $vendorShippingDiscount = $order->free_delivery_bearer == 'seller' && $order->is_shipping_free ? $order->extra_discount : 0;
    $netIncomes = app(TransactionReportService::class)->getNetIncomes(transaction: $transaction);
@endphp
<x-paper :title="translate('order_Transaction_Statement')" :subject="$transaction->order_id">
    <x-paper.answer :figures="[translate('order_Amount') => $written($order->order_amount)]"/>
    <x-paper.facts :facts="[
        translate('order_ID') => $transaction['order_id'],
        translate('date') => $transaction->created_at?->format('Y-m-d'),
        translate('vendor_Info') => $transaction['seller_is'] == 'admin' ? getInHouseShopConfig(key: 'name') : ($transaction->seller?->shop?->name ?? translate('not_found')),
        translate('customer_Info') => isset($transaction->customer)
            ? $transaction->customer->f_name . ' ' . $transaction->customer->l_name
            : ($order?->is_guest ? translate('guest_customer') : translate('not_found')),
        translate('delivered_By') => $order->delivery_type == 'self_delivery' && !empty($order->delivery_man_id)
            ? translate('delivery_man') . (isset($order->deliveryMan->seller_id) ? ' (' . ($order->deliveryMan->seller_id == 0 ? translate('admin') : translate('vendor')) . ')' : '')
            : translateIfKnown($transaction->delivery_type),
        translate('payment_Method') => in_array($order->payment_method, ['cash', 'cash_on_delivery', 'pay_by_wallet', 'offline_payment'])
            ? translateIfKnown(str_replace('_', ' ', $order->payment_method))
            : translate('digital_payment'),
        translate('payment_Status') => $order->payment_status === 'paid' ? translate('paid') : translate('unpaid'),
    ]"/>
    <x-paper.rows :rows="[
        translate('total_Product_Amount') => $written($goods),
        translate('product_Discount') => $written($transaction->order_details_sum_discount),
        translate('coupon_Discount') => $written($order->discount_amount ?? 0),
        translate('referral_Discount') => $written($order->refer_and_earn_discount ?? 0),
        translate('discounted_Amount') => $written($goodsAfterTheirDiscounts - $couponOffTheGoods - $tillDiscount),
        translate('VAT/TAX') => $written($transaction['tax']),
        translate('delivery_Charge') => $written($order->shipping_cost),
        translate('deliveryman_incentive') => $written($order->delivery_type == 'self_delivery' && $order->delivery_man_id ? $order->deliveryman_charge : 0),
    ]" :measures="[
        translate('total_Product_Amount') => $goods,
        translate('product_Discount') => $transaction->order_details_sum_discount,
        translate('coupon_Discount') => $order->discount_amount ?? 0,
        translate('referral_Discount') => $order->refer_and_earn_discount ?? 0,
        translate('discounted_Amount') => $goodsAfterTheirDiscounts - $couponOffTheGoods - $tillDiscount,
        translate('VAT/TAX') => $transaction['tax'],
        translate('delivery_Charge') => $order->shipping_cost,
        translate('deliveryman_incentive') => $order->delivery_type == 'self_delivery' && $order->delivery_man_id ? $order->deliveryman_charge : 0,
    ]" :total="[translate('order_Amount') => $written($order->order_amount)]"/>
    <x-paper.rows :heading="translate('additional_information')" :rows="[
        translate('admin_Discount') => $written($adminCouponDiscount + $adminShippingDiscount + ($order->refer_and_earn_discount ?? 0) + ($transaction['seller_is'] == 'admin' ? $tillDiscount : 0)),
        translate('vendor_Discount') => $written($vendorCouponDiscount + $vendorShippingDiscount + ($transaction['seller_is'] == 'seller' ? $tillDiscount : 0)),
        translate('admin_Commission') => $written($transaction['admin_commission']),
        translate('admin_Net_Income') => $written($netIncomes['admin']),
        translate('vendor_Net_Income') => $written($netIncomes['vendor']),
    ]" :measures="[
        translate('admin_Discount') => $adminCouponDiscount + $adminShippingDiscount + ($order->refer_and_earn_discount ?? 0) + ($transaction['seller_is'] == 'admin' ? $tillDiscount : 0),
        translate('vendor_Discount') => $vendorCouponDiscount + $vendorShippingDiscount + ($transaction['seller_is'] == 'seller' ? $tillDiscount : 0),
        translate('admin_Commission') => $transaction['admin_commission'],
        translate('admin_Net_Income') => $netIncomes['admin'],
        translate('vendor_Net_Income') => $netIncomes['vendor'],
    ]"/>
</x-paper>
