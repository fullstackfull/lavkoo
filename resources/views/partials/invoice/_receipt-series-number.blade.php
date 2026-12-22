{{--
    The invoice number of the company that sold a till's order (GCC-13, D1-03), on the receipt the till prints: a line of its own under the
    order id, and the same number every other copy of this order's invoice prints. See partials/invoice/_series-number, which says when there
    is one and why there is none today.

    Included at the start of its line, so that a receipt with no number is byte for byte what it was. Needs $order.
--}}
@use('App\Services\Storefront\InvoiceNumberAllocator')
@php($invoiceSeriesNumber = app(InvoiceNumberAllocator::class)->allocate($order))
@if($invoiceSeriesNumber !== null)
            <tr>
                <td class="text-center text-dark">{{ translate('invoice_number') }} : {{ $invoiceSeriesNumber }}</td>
            </tr>
@endif
