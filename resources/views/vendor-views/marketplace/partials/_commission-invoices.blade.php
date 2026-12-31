{{-- What the platform invoiced this shop for its commission, one paper for each settlement. --}}
@if ($commissionInvoices->isNotEmpty())
    <section class="k-pane k-sheet" id="commission-invoices">
        <h2 class="k-title">{{ translate('invoices_for_commission') }}</h2>
        <div class="k-table-wrap">
            <table class="k-table k-table--folds">
                <thead><tr><th>{{ translate('Invoice') }}</th><th>{{ translate('invoice_date') }}</th><th class="k-table__num">{{ translate('amount') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($commissionInvoices as $invoice)
                        <tr>
                            <td class="k-cell--grows"><bdi><b>{{ $invoice->formatted }}</b></bdi></td>
                            <td data-k-name="{{ translate('invoice_date') }}"><time>{{ dateForItsReaders($invoice->allocated_at, 'j M Y') }}</time></td>
                            <td class="k-table__num" data-k-name="{{ translate('amount') }}"><b class="k-num">{{ amountWithCode(amount: $invoice->total_amount, currencyCode: $invoice->currency) }}</b></td>
                            <td class="k-cell--do"><a class="k-btn k-btn--secondary" href="{{ route('vendor.business-settings.payouts.commission-invoice', $invoice->id) }}"><x-k.icon name="download" :size="16" />{{ translate('download') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
