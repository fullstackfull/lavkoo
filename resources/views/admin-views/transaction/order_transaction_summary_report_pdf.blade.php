@php
    $currencyOf = static fn (array $block): ?string => count($moneyBlocks) > 1 ? orderCurrencyCode(order: $block) : null;
@endphp
<x-paper :title="translate('order_Transaction_Statement')" :subject="$duration">
    <x-paper.facts :facts="[
        translate('duration') => translateIfKnown($duration),
        translate('total_Order') => $data['total_orders'],
        translate('vendor_Info') => translateIfKnown($seller_info),
        translate('in_House_Order') => $data['in_house_orders'],
        translate('customer_Info') => translateIfKnown($customer_info),
        translate('vendor_Order') => $data['seller_orders'],
        translate('status') => translateIfKnown($status),
        translate('total_In-House_Products') => $data['total_in_house_products'],
        translate('total_Stores') => $data['total_stores'],
    ]"/>
    @foreach ($moneyBlocks as $block)
        <x-paper.rows :currency="$currencyOf($block)" :rows="[
            translate('total_Ordered_Product_Price') => orderMoney(order: $block, amount: $block['totals']['total_ordered_product_price']),
            translate('total_Product_Discount') => orderMoney(order: $block, amount: $block['totals']['total_product_discount']),
            translate('total_Coupon_Discount') => orderMoney(order: $block, amount: $block['totals']['total_coupon_discount']),
            translate('total_Referral_Discount') => orderMoney(order: $block, amount: $block['totals']['total_referral_discount']),
            translate('total_Discounted_Amount') => orderMoney(order: $block, amount: $block['totals']['total_discounted_amount']),
            translate('total_tax') => orderMoney(order: $block, amount: $block['totals']['total_tax']),
            translate('total_Delivery_Charge') => orderMoney(order: $block, amount: $block['totals']['total_delivery_charge']),
            translate('total_Deliveryman_incentive') => orderMoney(order: $block, amount: $block['totals']['total_deliveryman_incentive']),
        ]" :total="[translate('total_Order_Amount') => orderMoney(order: $block, amount: $block['totals']['total_order_amount'])]"/>
        <x-paper.rows :heading="translate('additional_information')" :currency="$currencyOf($block)" :rows="[
            translate('admin_Discount') => orderMoney(order: $block, amount: $block['totals']['total_admin_discount']),
            translate('vendor_Discount') => orderMoney(order: $block, amount: $block['totals']['total_seller_discount']),
            translate('admin_Commission') => orderMoney(order: $block, amount: $block['totals']['total_admin_commission']),
            translate('admin_Net_Income') => orderMoney(order: $block, amount: $block['totals']['total_admin_net_income']),
            translate('vendor_Net_Income') => orderMoney(order: $block, amount: $block['totals']['total_seller_net_income']),
        ]"/>
    @endforeach
</x-paper>
