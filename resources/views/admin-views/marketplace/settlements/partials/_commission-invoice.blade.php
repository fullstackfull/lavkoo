{{-- The invoice of the platform for the commission of this settlement: its number and its paper, or what stands in its way. --}}
<section class="k-pane k-sheet k-with-it" id="commission-invoice">
    <h2 class="k-title">{{ translate('invoice_for_commission') }}</h2>
    @if ($commissionInvoice)
        <dl class="k-with-it__facts">
            <div><dt>{{ translate('Invoice') }}</dt><dd><b dir="ltr">{{ $commissionInvoice->formatted }}</b></dd></div>
            <div><dt>{{ translate('amount') }}</dt><dd class="k-num">{{ $settlementCurrency->format(amount: $commissionInvoice->total_amount, currency: $commissionInvoice->currency) }}</dd></div>
            <div><dt>{{ translate('Invoice_Date') }}</dt><dd><time>{{ dateForItsReaders($commissionInvoice->allocated_at, 'j M Y') }}</time></dd></div>
        </dl>
        <a class="k-btn k-btn--secondary" href="{{ route('admin.marketplace.settlements.commission-invoice', $commissionInvoice->id) }}"><x-k.icon name="download" :size="16" />{{ translate('download_invoice') }}</a>
    @elseif ($whyNoInvoice)
        <p class="k-note">{{ translate($whyNoInvoice) }}</p>
    @else
        <form action="{{ route('admin.marketplace.settlements.write-invoice', $settlement->id) }}" method="post">
            @csrf
            <button class="k-btn k-btn--primary"><x-k.icon name="file-text" :size="16" />{{ translate('write_the_invoice') }}</button>
        </form>
    @endif
</section>
