@use('App\Services\DiscountShares\WhoBoreTheDiscounts')
@php
    $whoBore = app(WhoBoreTheDiscounts::class);
    $borne = $whoBore->asReported(order: $transaction);
    $couponType = $transaction->coupon?->coupon_type;
    $expenseTypes = array_filter([
        $couponType !== null && ($transaction->coupon_discount_bearer == 'seller' || $borne['coupon']['shop'] > 0)
            ? ($couponType == 'free_delivery' ? translate('free_delivery') : translateIfKnown(str_replace('_', ' ', $couponType)))
            : null,
        $borne['set']['shop'] > 0 ? translate('set_discount') : null,
        $transaction->free_delivery_bearer == 'seller' && $transaction->extra_discount_type ? translateIfKnown(str_replace('_', ' ', $transaction->extra_discount_type)) : null,
    ]);
    $written = static fn (mixed $sum): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $sum), currencyCode: getCurrencyCode());
    $measures = [
        translate('coupons_and_set_discounts') => $whoBore->borneBy(order: $transaction, party: 'shop'),
        translate('free_delivery') => $transaction->free_delivery_bearer == 'seller' ? $transaction->extra_discount : 0,
    ];
    $spent = $written(array_sum($measures));
@endphp
<x-paper :title="translate('expense_Transaction_Statement')" :subject="$transaction->id">
    <x-paper.answer :figures="[translate('expense_Amount') => $spent]"/>
    <x-paper.facts :facts="[
        translate('order_ID') => $transaction->id,
        translate('transaction_Date') => date_format($transaction->orderTransaction->updated_at, 'Y-m-d'),
        translate('XID') => ucfirst($transaction->orderTransaction->transaction_id),
        translate('expense_Type') => implode(' + ', $expenseTypes),
    ]"/>
    <x-paper.rows :rows="array_map($written, $measures)" :measures="$measures" :total="[translate('expense_Amount') => $spent]"/>
</x-paper>
