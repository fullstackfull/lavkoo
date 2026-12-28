{{-- The customer's own copy of an invoice: the website's, the customer app's and the one the letter of the order carries. --}}
<x-paper.invoice
    :order="$order"
    :settings="$invoiceSettings ?? []"
    is-customers
    :billing="$order->billingAddressSnapshot()"
    :shipping="$order->shippingAddressSnapshot()"
    :currency="getCurrencyCode(type: 'web')"
/>
