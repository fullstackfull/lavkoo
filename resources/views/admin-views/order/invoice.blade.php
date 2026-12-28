{{-- The platform's copy of an invoice, with the customs duty as it was quoted. --}}
<x-paper.invoice
    :order="$order"
    :settings="$invoiceSettings ?? []"
    :billing="$order->billing_address_data"
    :shipping="$order->shipping_address_data"
    customs
/>
