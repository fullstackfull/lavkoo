{{-- Which order it is, from when, and how it is paid. --}}
@php
    $order = $data['order'] ?? null;
    $payment = $order ? translateIfKnown(str_replace('_', ' ', $order->payment_method)) : translate('cash_on_delivery');
    $paid = ($order?->payment_status ?? 'unpaid') === 'paid' ? translate('paid') : translate('unpaid');
@endphp
<x-letter.facts :facts="[
    translate('order_number') => $order->id ?? '432121',
    translate('order_date') => dateForItsReaders($order->created_at ?? now(), 'j F Y, H:i'),
    translate('payment_method') => $payment,
    translate('payment_status') => $paid,
]"/>
