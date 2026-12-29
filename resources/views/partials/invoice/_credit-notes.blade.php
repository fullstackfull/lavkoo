{{--
    The credit notes of an invoiced order (R-018), each on a sheet of its own behind the invoice, so that everybody who can open the invoice holds them.

    Prints nothing at all unless credit notes are switched on (`gcc.invoice.credit_notes`, which ships off), the invoice carries a
    number of its company and money of the order was given back after it. Needs $order; reads $invoiceSettings of the invoice that includes it.
    The three invoices include it, so it brings its own dress; the admin's names the sheet it lies on with $sheetOfTheNote.
--}}
@use('App\Services\Refund\CreditNotes')
@foreach (app(CreditNotes::class)->issue($order) as $creditNote)
    @php
        $payer = !empty((array) $order->billing_address_data) ? $order->billing_address_data : $order->shipping_address_data;
        $payerName = $payer->contact_person_name ?? ($order->customer ? nameForItsReaders(trim($order->customer['f_name'] . ' ' . $order->customer['l_name'])) : '');
    @endphp
    <x-paper.invoice-style/>
    <pagebreak @if ($sheetOfTheNote ?? null) page-selector="{{ $sheetOfTheNote }}" @endif/>
    <div class="deed">
        <x-paper.invoice-head :title="translate('credit_note')" :number="$creditNote->formatted"/>
        <x-paper.strip
            :facts="[
                translate('of_the_invoice') => $creditNote->invoice_number,
                translate('Order_ID') => $creditNote->order_id,
                translate('credit_note_date') => dateForItsReaders($creditNote->allocated_at, 'j F Y'),
            ]"
            :sum="[translate('amount_given_back') => accountMoney(currencyCode: $creditNote->currency, amount: $creditNote->amount)]"
        />
        <table class="deed-parties">
            <tr>
                <td width="50%"><x-paper.issuer :order="$order" :settings="$invoiceSettings ?? []"/></td>
                <td width="50%" class="is-last">
                    @if ($payerName !== '')
                        <div class="deed-quiet">{{ translate('given_back_to') }}</div>
                        <div class="deed-strong">{{ $payerName }}</div>
                    @endif
                </td>
            </tr>
        </table>
        <table class="deed-close">
            <tr>
                <td width="50%">{{ translate('a_credit_note_goes_with_its_invoice') }}</td>
                <td width="50%"><x-paper.stamp/></td>
            </tr>
        </table>
    </div>
@endforeach
