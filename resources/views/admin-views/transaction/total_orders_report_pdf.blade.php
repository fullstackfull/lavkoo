@use('App\Services\Reports\PeriodInWords')
@php
    $period = PeriodInWords::of(period: $data['date_type'], from: $data['from'] ?? null, to: $data['to'] ?? null);
    $written = static fn (array $block, string $total): string => orderMoney(order: $block['order'], amount: $block['totals'][$total]);
    $severalMonies = count($data['total_blocks']) > 1;
    $answers = [];
    foreach ($data['total_blocks'] as $block) {
        $answers[] = [$severalMonies ? orderCurrencyCode(order: $block['order']) : translate('total_Ordered_Amount'), $written($block, 'order_amount')];
    }
@endphp
<x-paper :title="translate('order_Report_Statement')" :subject="$period">
    <x-paper.answer :figures="$answers" :says="$severalMonies ? translate('total_Ordered_Amount') : null"/>
    <x-paper.facts :facts="[
        translate('duration') => $period,
        translate('total_Order') => number_format($data['total_orders']),
        translate('vendor_Info') => translateIfKnown($data['seller']),
        translate('type') => translateIfKnown($data['type']),
    ]"/>
    @foreach ($data['total_blocks'] as $block)
        <x-paper.rows :currency="$severalMonies ? orderCurrencyCode(order: $block['order']) : null" :rows="[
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
        ]" :measures="[
            translate('total_Ordered_Amount') => $block['totals']['order_amount'],
            translate('total_Ordered_Return_Amount') => $block['totals']['return_amount'],
            translate('total_Ordered_Due_Amount') => $block['totals']['due_amount'],
            translate('total_Product_Discount') => $block['totals']['product_discount'],
            translate('total_Coupon_Discount') => $block['totals']['coupon_discount'],
            translate('total_Referral_Discount') => $block['totals']['referral_discount'],
            translate('total_Shipping_Charge') => $block['totals']['delivery_charge'],
            translate('total_tax') => $block['totals']['tax'],
            translate('total_Order_Commission') => $block['totals']['commission'],
            translate('total_Deliveryman_Incentive') => $block['totals']['deliveryman_incentive'],
        ]"/>
    @endforeach
</x-paper>
