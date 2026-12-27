@php
    $written = static fn (array $block, string $total): string => orderMoney(order: $block, amount: $block['totals'][$total]);
@endphp
<x-paper :title="translate('expense_Transaction_Statement')" :subject="$data['duration']">
    <x-paper.facts :facts="[
        translate('duration') => translateIfKnown($data['duration']),
    ]"/>
    @foreach ($expenseBlocks as $block)
        <x-paper.rows :currency="count($expenseBlocks) > 1 ? orderCurrencyCode(order: $block) : null" :rows="[
            translate('total_Expense_Amount') => $written($block, 'total_expense'),
            translate('free_Delivery_Amount') => $written($block, 'free_delivery'),
            translate('coupon_Discount_Amount') => $written($block, 'coupon_discount'),
            ...($block['totals']['set_discount'] > 0 ? [translate('set_discount') => $written($block, 'set_discount')] : []),
            translate('referral_Discount_Amount') => $written($block, 'referral_discount'),
            translate('free_Shipping_Over_Order_Amount_Discount') => $written($block, 'free_over_amount_discount'),
        ]"/>
    @endforeach
</x-paper>
