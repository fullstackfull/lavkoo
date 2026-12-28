@php
    $written = static fn (array $block, string $total): string => orderMoney(order: $block, amount: $block['totals'][$total]);
    $severalMonies = count($expenseBlocks) > 1;
    $answers = [];
    foreach ($expenseBlocks as $block) {
        $answers[] = [$severalMonies ? orderCurrencyCode(order: $block) : translate('total_Expense_Amount'), $written($block, 'total_expense')];
    }
@endphp
<x-paper :title="translate('expense_Transaction_Statement')" :subject="$data['duration']">
    <x-paper.answer :figures="$answers" :says="$severalMonies ? translate('total_Expense_Amount') : null"/>
    <x-paper.facts :facts="[
        translate('duration') => translateIfKnown($data['duration']),
    ]"/>
    @foreach ($expenseBlocks as $block)
        <x-paper.rows :currency="$severalMonies ? orderCurrencyCode(order: $block) : null" :rows="[
            translate('free_Delivery_Amount') => $written($block, 'free_delivery'),
            translate('coupon_Discount_Amount') => $written($block, 'coupon_discount'),
            ...($block['totals']['set_discount'] > 0 ? [translate('set_discount') => $written($block, 'set_discount')] : []),
            translate('referral_Discount_Amount') => $written($block, 'referral_discount'),
            translate('free_Shipping_Over_Order_Amount_Discount') => $written($block, 'free_over_amount_discount'),
        ]" :measures="[
            translate('free_Delivery_Amount') => $block['totals']['free_delivery'],
            translate('coupon_Discount_Amount') => $block['totals']['coupon_discount'],
            translate('set_discount') => $block['totals']['set_discount'],
            translate('referral_Discount_Amount') => $block['totals']['referral_discount'],
            translate('free_Shipping_Over_Order_Amount_Discount') => $block['totals']['free_over_amount_discount'],
        ]" :total="[translate('total_Expense_Amount') => $written($block, 'total_expense')]"/>
    @endforeach
</x-paper>
