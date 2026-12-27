@php
    $written = static fn (array $block, string $total): string => orderMoney(order: $block['order'], amount: $block['totals'][$total]);
@endphp
<x-paper :title="translate('order_Report_Statement')" :subject="$data['date_type']">
    <x-paper.facts :facts="[
        translate('duration') => translateIfKnown(str_replace('_', ' ', $data['date_type'])),
        translate('total_Order') => $data['total_orders'],
        translate('vendor_Info') => translateIfKnown($data['seller']),
        translate('type') => translateIfKnown($data['type']),
    ]"/>
    @foreach ($data['total_blocks'] as $block)
        <x-paper.rows :currency="count($data['total_blocks']) > 1 ? orderCurrencyCode(order: $block['order']) : null" :rows="[
            translate('total_Ordered_Amount') => $written($block, 'order_amount'),
            translate('total_Ordered_Return_Amount') => $written($block, 'return_amount'),
            translate('total_Ordered_Due_Amount') => $written($block, 'due_amount'),
            translate('total_Product_Discount') => $written($block, 'product_discount'),
            translate('total_Coupon_Discount') => $written($block, 'coupon_discount'),
            translate('total_Referral_Discount') => $written($block, 'referral_discount'),
            translate('total_Shipping_Charge') => $written($block, 'delivery_charge'),
            translate('total_tax') => $written($block, 'tax'),
            translate('total_Order_Commission') => $written($block, 'commission'),
            translate('total_Deliveryman_Incentive') => $written($block, 'deliveryman_incentive'),
        ]"/>
    @endforeach
</x-paper>
