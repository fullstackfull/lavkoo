{{-- What the platform invoiced this shop for its commission, one paper for each settlement. --}}
@if ($commissionInvoices->isNotEmpty())
    <section class="k-pane k-draws-of" id="commission-invoices">
        <header><h2>{{ translate('invoices_for_commission') }}</h2></header>
        <div class="k-table-wrap">
            <table class="k-table k-table--folds">
                <thead><tr><th>{{ translate('Invoice') }}</th><th>{{ translate('Invoice_Date') }}</th><th class="k-table__num">{{ translate('amount') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($commissionInvoices as $invoice)
                        <tr>
                            <td class="k-cell--grows"><bdi><b>{{ $invoice->formatted }}</b></bdi></td>
                            <td data-k-name="{{ translate('Invoice_Date') }}"><time>{{ dateForItsReaders($invoice->allocated_at, 'j M Y') }}</time></td>
                            <td class="k-table__num" data-k-name="{{ translate('amount') }}"><b class="k-num">{{ amountWithCode(amount: $invoice->total_amount, currencyCode: $invoice->currency) }}</b></td>
                            <td class="k-cell--do"><a class="k-btn k-btn--secondary" href="{{ route('vendor.business-settings.payouts.commission-invoice', $invoice->id) }}"><x-k.icon name="download" :size="16" />{{ translate('download') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
