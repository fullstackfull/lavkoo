{{-- The shop's copy of the invoice of one of its orders. --}}
<x-paper.invoice
    :order="$order"
    :settings="$invoiceSettings ?? []"
    :billing="$order->billing_address_data"
    :shipping="$order->shipping_address_data"
    :currency="getCurrencyCode(type: 'default')"
/>
