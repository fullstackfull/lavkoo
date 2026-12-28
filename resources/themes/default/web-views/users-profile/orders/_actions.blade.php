{{-- What can be done with an order from the list. --}}
@if($order->edited_status == 1 && $order?->latestEditHistory?->order_due_payment_status == 'unpaid' && $order?->latestEditHistory?->order_due_payment_method != "offline_payment" && $order?->latestEditHistory?->order_due_payment_method != "cash_on_delivery" && $order?->latestEditHistory?->order_due_amount > 0)
    <x-lk.button kind="main" small icon="wallet" data-toggle="modal" data-target="#choosePaymentMethodModal-{{ $order->id }}">{{ translate('Pay_Due') }}</x-lk.button>
@endif
<x-lk.button kind="round" icon="download" :href="route('generate-invoice', [$order->id])" :label="translate('Download_Invoice')" />
