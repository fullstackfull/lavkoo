{{--
    The invoice number of the company that issued this invoice (GCC-13, D1-03), printed as a row of its own BESIDE the order id and never
    instead of it: the order id is what a customer, a courier and the support screens all quote, and it does not change.

    Prints nothing at all unless the series is switched on (`gcc.invoice.series.enabled`, which ships off), a format is configured (the
    owner's decision -- there is no default) and this order's company has a series key. So today's invoice, Saudi Arabia's included, is
    byte for byte what it was. Needs $order.

    The customer's own copy (the website's, the customer app's and the one the order e-mail carries) includes it at the start of its line,
    because an indented include prints its indentation even where there is no number.
--}}
@use('App\Services\Storefront\InvoiceNumberAllocator')
@php($invoiceSeriesNumber = app(InvoiceNumberAllocator::class)->allocate($order))
@if($invoiceSeriesNumber !== null)
    <tr>
        <td class="px-2 pt-1 pb-1">{{ translate('invoice_number') }}</td>
        <td class="px-2 pt-1 pb-1">: <span class="text-dark">{{ $invoiceSeriesNumber }}</span></td>
    </tr>
@endif
