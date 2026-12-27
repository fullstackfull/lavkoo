@use('App\Services\DiscountShares\WhoBoreTheDiscounts')
@php
    $whoBore = app(WhoBoreTheDiscounts::class);
    $borne = $whoBore->asReported(order: $transaction);
    $couponType = $transaction->coupon?->coupon_type;
    $expenseTypes = array_filter([
        $couponType !== null && ($transaction->coupon_discount_bearer == 'inhouse' || $borne['coupon']['platform'] > 0)
            ? ($couponType == 'free_delivery' ? translate('free_delivery') : translateIfKnown(str_replace('_', ' ', $couponType)))
            : null,
        $borne['set']['platform'] > 0 ? translate('set_discount') : null,
        $transaction->free_delivery_bearer == 'admin' && $transaction->extra_discount_type ? translateIfKnown(str_replace('_', ' ', $transaction->extra_discount_type)) : null,
        $transaction->refer_and_earn_discount > 0 ? translate('Referral_Discount') : null,
    ]);
@endphp
<x-paper :title="translate('expense_Transaction_Statement')" :subject="$transaction->id">
    <x-paper.facts :facts="[
        translate('order_ID') => $transaction->id,
        translate('transaction_Date') => date_format($transaction->orderTransaction->updated_at, 'Y-m-d'),
        translate('XID') => ucfirst($transaction->orderTransaction->transaction_id),
        translate('expense_Type') => implode(' + ', $expenseTypes),
    ]"/>
    <x-paper.rows :rows="[
        translate('expense_Amount') => setCurrencySymbol(amount: usdToDefaultCurrency(amount: ($transaction?->refer_and_earn_discount ?? 0) + $whoBore->borneBy(order: $transaction, party: 'platform') + ($transaction->free_delivery_bearer == 'admin' ? $transaction->extra_discount : 0)), currencyCode: getCurrencyCode()),
    ]"/>
</x-paper>
