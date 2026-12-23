{{--
    The credit notes of an invoiced order (R-018), each on a page of its own behind the invoice, so that everybody who can open the invoice holds them.

    Prints nothing at all unless credit notes are switched on with a format (`gcc.invoice.credit_notes`, which ships off and has none), the invoice carries a
    number of its company and money of the order was given back after it. Needs $order; reads $invoiceSettings of the invoice that includes it.
--}}
@use('App\Services\Refund\CreditNotes')
@foreach(app(CreditNotes::class)->issue($order) as $creditNote)
<div class="main-content" style="page-break-before: always">
    <table class="table">
        <tbody>
        <tr>
            <td class="text-left p-2">
                <h1 class="fs-20 mb-2">{{ translate('credit_note') }}</h1>
            </td>
            <td class="text-right p-2">
                @include('partials.invoice._issuer')
            </td>
        </tr>
        </tbody>
    </table>
    <table>
        <tbody>
        <tr>
            <td class="px-2 pt-1 pb-1">{{ translate('credit_note_number') }}</td>
            <td class="px-2 pt-1 pb-1">: <span class="text-dark fw-semibold">{{ $creditNote->formatted }}</span></td>
        </tr>
        <tr>
            <td class="px-2 pt-1 pb-1">{{ translate('credit_note_date') }}</td>
            <td class="px-2 pt-1 pb-1">: <span class="text-dark">{{ date('M d ,Y', strtotime($creditNote->allocated_at)) }}</span></td>
        </tr>
        <tr>
            <td class="px-2 pt-1 pb-1">{{ translate('of_the_invoice') }}</td>
            <td class="px-2 pt-1 pb-1">: <span class="text-dark">{{ $creditNote->invoice_number }}</span></td>
        </tr>
        <tr>
            <td class="px-2 pt-1 pb-1">{{ translate('Order_ID') }}</td>
            <td class="px-2 pt-1 pb-1">: <span class="text-dark">#{{ $creditNote->order_id }}</span></td>
        </tr>
        <tr>
            <td class="px-2 pt-1 pb-1">{{ translate('amount_given_back') }}</td>
            <td class="px-2 pt-1 pb-1">: <span class="text-dark fw-semibold">{{ accountMoney(currencyCode: $creditNote->currency, amount: $creditNote->amount) }}</span></td>
        </tr>
        </tbody>
    </table>
</div>
@endforeach
